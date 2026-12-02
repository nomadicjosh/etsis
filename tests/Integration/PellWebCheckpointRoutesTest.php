<?php

declare(strict_types=1);

namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;

final class PellWebCheckpointRoutesTest extends TestCase
{
    public static function schemas(): array
    {
        return ['original schema' => ['5.0d'], 'new schema' => ['5.0e']];
    }

    #[DataProvider('schemas')]
    public function testActualWebUploadRoutesPreserveScopeCsrfPrivacyAndIndependentFederalFacts(string $schema): void
    {
        $process = new Process([PHP_BINARY, '-d', 'memory_limit=96M',
            dirname(__DIR__) . '/Support/ConsoleStatusSmoke.php', 'check-pell-web-checkpoints', $schema]);
        $process->setTimeout(20);
        $process->run();
        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput() . $process->getOutput());
    }
}
