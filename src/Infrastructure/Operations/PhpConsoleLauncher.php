<?php

declare(strict_types=1);

namespace Infrastructure\Operations;

use Domain\Shared\Operations\ConsoleLauncher;
use Domain\Shared\ValueObject\EntityId;
use RuntimeException;
use Symfony\Component\Process\Process;

/** No shell, command text, browser options, environment values or process output cross this boundary. */
final readonly class PhpConsoleLauncher implements ConsoleLauncher
{
    public function __construct(private string $binary, private string $project, private string $directory)
    {
    }

    public function ready(): bool
    {
        return str_starts_with($this->binary, '/') && !str_contains($this->binary, "\0")
        && !str_contains($this->binary, '://')
        && \Infrastructure\Backup\PrivateBackupPaths::reachable($this->binary)
        && is_file($this->binary) && is_executable($this->binary)
        && !str_contains(strtolower(basename($this->binary)), 'fpm') && is_file($this->project . '/codex');
    }

    public function launch(EntityId $operation): void
    {
        if (!$this->ready()) {
            throw new RuntimeException('The reviewed CLI interpreter is unavailable.');
        }
        new \Infrastructure\Backup\PrivateBackupPaths(\Codefy\Framework\Helpers\public_path())
            ->directory($this->directory);
        $path = $this->directory . '/launch.lock';
        new \Infrastructure\Backup\PrivateBackupPaths(\Codefy\Framework\Helpers\public_path())->canonical($path);
        if (file_exists($path) && !is_file($path)) {
            throw new RuntimeException('Server operation launch storage needs review.');
        }
        $mask = umask(0077);
        try {
            $lock = @fopen($path, 'c+b');
        } finally {
            umask($mask);
        }
        if ($lock === false) {
            throw new RuntimeException('Server operation launch is unavailable.');
        }
        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                throw new RuntimeException('Another bounded server operation is running.');
            }
            $this->execute($operation);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function execute(EntityId $operation): void
    {
        $p = new Process([
            $this->binary, '-d', 'memory_limit=96M', $this->project . '/codex',
            'sis:operations:run', '--apply', '--operation=' . $operation->value,
        ], $this->project, ['XDEBUG_MODE' => 'off']);
        $p->setTimeout(10);
        $p->disableOutput();
        try {
            $p->run();
        } finally {
            if ($p->isRunning()) {
                $p->stop(0, 9);
            }
        }
        if (!$p->isSuccessful()) {
            throw new RuntimeException('The bounded server operation did not finish.');
        }
    }
    public function __debugInfo(): array
    {
        return ['runner' => '[configured bounded CLI runner]'];
    }
}
