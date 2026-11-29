<?php

declare(strict_types=1);

namespace Infrastructure\Operations;

use Domain\Scheduling\Service\OnlineMeetingLocks;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Backup\PrivateBackupPaths;
use RuntimeException;

use function Codefy\Framework\Helpers\public_path;
use function Codefy\Framework\Helpers\trans;

final readonly class LocalOnlineMeetingLocks implements OnlineMeetingLocks
{
    public function __construct(private string $directory)
    {
    }
    public function exclusively(EntityId $id, callable $work): mixed
    {
        $paths = new PrivateBackupPaths(public_path());
        $paths->canonical($this->directory);
        if (
            !is_dir($this->directory) &&
            !@mkdir($this->directory, 0700, true) &&
            !is_dir($this->directory)
        ) {
            throw new RuntimeException(
                trans(
                    "Online meeting operation storage is unavailable.",
                ),
            );
        }
        $paths->directory($this->directory);
        $path = $this->directory . "/" . $id->value . ".lock";
        $paths->canonical($path);
        if (file_exists($path) && !is_file($path)) {
            throw new RuntimeException(
                trans(
                    "Online meeting operation storage needs review.",
                ),
            );
        }
        $mask = umask(0077);
        try {
            $file = @fopen($path, "c+b");
        } finally {
            umask($mask);
        }
        if ($file === false) {
            throw new RuntimeException(
                trans(
                    "Online meeting operation lock is unavailable.",
                ),
            );
        }
        try {
            if (!flock($file, LOCK_EX | LOCK_NB)) {
                throw new RuntimeException(
                    trans(
                        "Another online meeting operation is running.",
                    ),
                );
            }
            return $work();
        } finally {
            flock($file, LOCK_UN);
            fclose($file);
        }
    }
}
