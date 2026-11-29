<?php

declare(strict_types=1);

namespace Infrastructure\Operations;

use Domain\Communications\Service\MessageCipher;
use Domain\Shared\Operations\ConsoleReceiptStorage;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Backup\PrivateBackupPaths;
use RuntimeException;
use Throwable;

use function Codefy\Framework\Helpers\public_path;

/** One private, bounded deployment inventory. Callers hold the nonblocking lock for every mutation. */
final readonly class PrivateConsoleReceipts implements ConsoleReceiptStorage
{
    public function __construct(private MessageCipher $cipher, private string $directory)
    {
    }

    private function safe(string $suffix = ''): string
    {
        $path = $this->directory . $suffix;
        new PrivateBackupPaths(public_path())->canonical($path);
        $public = realpath(public_path());
        if ($public === false || $this->directory === $public || str_starts_with($this->directory, $public . '/')) {
            throw new RuntimeException('Operations storage must remain private.');
        }
        return $path;
    }

    public function exclusively(callable $work): mixed
    {
        $this->safe();
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            throw new RuntimeException('Private operations storage is unavailable.');
        }
        if (!@chmod($this->directory, 0700)) {
            throw new RuntimeException('Private operations storage is unavailable.');
        }
        new PrivateBackupPaths(public_path())->directory($this->directory);
        $path = $this->safe('/operation.lock');
        if (file_exists($path) && !is_file($path)) {
            throw new RuntimeException('Operations control storage needs review.');
        }
        $mask = umask(0077);
        try {
            $lock = @fopen($path, 'c+b');
        } finally {
            umask($mask);
        }
        if ($lock === false) {
            throw new RuntimeException('Operations controls are unavailable.');
        }
        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                throw new RuntimeException('Another operation is running. Retry shortly.');
            }
            return $work();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function inventory(): array
    {
        $this->safe();
        if (!is_dir($this->directory)) {
            return [];
        }
        $ids = [];
        $visited = 0;
        foreach (new \DirectoryIterator($this->directory) as $entry) {
            if ($entry->isDot()) {
                continue;
            }
            if (++$visited > 210) {
                throw new RuntimeException('Review the bounded operations inventory.');
            }
            $this->safe('/' . $entry->getFilename());
            if (in_array($entry->getFilename(), ['operation.lock', 'launch.lock'], true)) {
                continue;
            }
            if (
                !$entry->isFile()
                || !preg_match('/^([0-9A-HJKMNP-TV-Z]{26})\.protected$/D', $entry->getFilename(), $m)
            ) {
                throw new RuntimeException('Review private operations storage.');
            }
            $ids[] = $m[1];
        }
        rsort($ids, SORT_STRING);
        return $ids;
    }

    public function find(EntityId $id): ?array
    {
        $path = $this->safe('/' . $id->value . '.protected');
        if (!file_exists($path)) {
            return null;
        }
        try {
            if (!is_file($path) || (@fileperms($path) & 0077) !== 0 || @filesize($path) > 131072) {
                throw new RuntimeException();
            }
            $sealed = @file_get_contents($path, false, null, 0, 131073);
            if (!is_string($sealed) || strlen($sealed) > 131072) {
                throw new RuntimeException();
            }
            $r = json_decode($this->cipher->open($sealed), true, 8, JSON_THROW_ON_ERROR);
            if (
                !is_array($r) || ($r['id'] ?? null) !== $id->value || !is_string($r['actor'] ?? null)
                || !in_array($r['status'] ?? null, ['prepared', 'running', 'completed', 'failed', 'uncertain'], true)
                || !is_int($r['created_at'] ?? null) || !is_string($r['token_hash'] ?? null)
            ) {
                throw new RuntimeException();
            }
            new EntityId($r['actor']);
            return $r;
        } catch (Throwable) {
            throw new RuntimeException('A private operations receipt needs review.');
        }
    }

    public function save(array $receipt): void
    {
        $id = new EntityId($receipt['id']);
        $path = $this->safe('/' . $id->value . '.protected');
        if (!file_exists($path)) {
            $ids = $this->inventory();
            foreach ($ids as $old) {
                $r = $this->find(new EntityId($old));
                if ($r['created_at'] < $receipt['created_at'] - 2592000 && $r['status'] !== 'running') {
                    if (!@unlink($this->safe('/' . $old . '.protected'))) {
                        throw new RuntimeException('Operations receipt retention could not finish.');
                    }
                }
            }
            if (count($this->inventory()) >= 200) {
                throw new RuntimeException('The operations receipt limit needs operator review.');
            }
        }
        $sealed = $this->cipher->seal(json_encode($receipt, JSON_THROW_ON_ERROR));
        if (strlen($sealed) > 131072) {
            throw new RuntimeException('The operations receipt exceeds its storage limit.');
        }
        $temporary = $this->safe('/' . $id->value . '.pending');
        $mask = umask(0077);
        try {
            $file = @fopen($temporary, 'xb');
        } finally {
            umask($mask);
        }
        if ($file === false) {
            throw new RuntimeException('The operations receipt could not be saved.');
        }
        try {
            if (@fwrite($file, $sealed) !== strlen($sealed) || !@fflush($file)) {
                throw new RuntimeException('The operations receipt could not be saved.');
            }
            if (function_exists('fsync') && !@fsync($file)) {
                throw new RuntimeException('The operations receipt could not be saved.');
            }
            fclose($file);
            $file = null;
            if (!@rename($temporary, $path)) {
                throw new RuntimeException('The operations receipt could not be saved.');
            }
        } finally {
            if (is_resource($file)) {
                fclose($file);
            }
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    public function page(EntityId $actor, ?EntityId $after = null): array
    {
        $rows = [];
        foreach ($this->inventory() as $id) {
            if ($after !== null && strcmp($id, $after->value) >= 0) {
                continue;
            }
            $r = $this->find(new EntityId($id));
            if ($r['actor'] === $actor->value) {
                $rows[] = $r;
                if (count($rows) >= 21) {
                    break;
                }
            }
        }
        return ['items' => array_slice($rows, 0, 20),
            'next_after' => count($rows) > 20 ? $rows[19]['id'] : null];
    }

    public function __debugInfo(): array
    {
        return ['receipts' => '[private encrypted operational receipts]'];
    }
}
