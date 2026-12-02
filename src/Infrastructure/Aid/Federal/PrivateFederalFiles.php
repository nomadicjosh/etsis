<?php

declare(strict_types=1);

namespace Infrastructure\Aid\Federal;

use Domain\Aid\Service\FederalFileStorage;
use Domain\Aid\ValueObject\FederalFile;
use Domain\Communications\Service\MessageCipher;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Backup\PrivateBackupPaths;
use RuntimeException;
use Throwable;

use function Codefy\Framework\Helpers\public_path;
use function Codefy\Framework\Helpers\storage_path;
use function Codefy\Framework\Helpers\trans;

/** Immutable encrypted artifacts, not a second financial event store. No automatic history deletion. */
final readonly class PrivateFederalFiles implements FederalFileStorage
{
    private const int MAX_SEALED_BYTES = 6291456;
    private const int MAX_ENVELOPE_BYTES = 3145728;
    private string $directory;

    public function __construct(
        private MessageCipher $cipher,
        ?string $directory = null,
    ) {
        $this->directory = $directory ?? storage_path("app/federal-exchange/files");
    }

    public function retain(FederalFile $file): void
    {
        try {
            $this->locked($file->id, true, function (string $path) use (
                $file,
            ): void {
                if (file_exists($path)) {
                    $retained = $this->load($file->id, $path);
                    if (
                        $retained->metadata() !== $file->metadata() ||
                        !hash_equals($retained->bytes(), $file->bytes())
                    ) {
                        throw self::unavailable();
                    }
                    return;
                }
                $envelope = json_encode(
                    [
                        "metadata" => $file->metadata(),
                        "body" => base64_encode($file->bytes()),
                    ],
                    JSON_THROW_ON_ERROR,
                );
                if (strlen($envelope) > self::MAX_ENVELOPE_BYTES) {
                    throw self::unavailable();
                }
                $sealed = $this->cipher->seal($envelope);
                if (
                    $sealed === "" ||
                    strlen($sealed) > self::MAX_SEALED_BYTES
                ) {
                    throw self::unavailable();
                }
                $pending = dirname($path) . "/" . bin2hex(random_bytes(16)) . ".pending";
                $mask = umask(0077);
                try {
                    $handle = @fopen($pending, "xb");
                } finally {
                    umask($mask);
                }
                if ($handle === false) {
                    throw self::unavailable();
                }
                try {
                    $this->regular($handle, $pending, self::MAX_SEALED_BYTES);
                    $offset = 0;
                    while ($offset < strlen($sealed)) {
                        $written = @fwrite(
                            $handle,
                            substr($sealed, $offset, 65536),
                        );
                        if ($written === false || $written === 0) {
                            throw self::unavailable();
                        }
                        $offset += $written;
                    }
                    if (!@fflush($handle) || !@fsync($handle)) {
                        throw self::unavailable();
                    }
                    fclose($handle);
                    $handle = null;
                    new PrivateBackupPaths(public_path())->canonical($path);
                    // The per-file nonblocking lock serializes cooperating writers; never replace a retained file.
                    if (file_exists($path) || !@link($pending, $path)) {
                        throw self::unavailable();
                    }
                    if (!@unlink($pending)) {
                        throw self::unavailable();
                    }
                } finally {
                    if (is_resource($handle)) {
                        fclose($handle);
                    }
                    @unlink($pending);
                }
            });
        } catch (Throwable) {
            throw self::unavailable();
        }
    }

    public function read(EntityId $id): FederalFile
    {
        try {
            return $this->locked($id, false, fn(string $path): FederalFile => $this->load($id, $path),);
        } catch (Throwable) {
            throw self::unavailable();
        }
    }

    private function locked(EntityId $id, bool $create, callable $work): mixed
    {
        $paths = new PrivateBackupPaths(public_path());
        $paths->canonical($this->directory);
        $public = realpath(public_path());
        if (
            $public === false ||
            $this->directory === $public ||
            str_starts_with($this->directory, $public . "/")
        ) {
            throw self::unavailable();
        }
        $slot = $this->directory . "/" . $id->value;
        $paths->canonical($slot);
        if (
            $create &&
            !is_dir($this->directory) &&
            !@mkdir($this->directory, 0700, true) &&
            !is_dir($this->directory)
        ) {
            throw self::unavailable();
        }
        $paths->directory($this->directory);
        if (
            $create &&
            !is_dir($slot) &&
            !@mkdir($slot, 0700) &&
            !is_dir($slot)
        ) {
            throw self::unavailable();
        }
        $paths->directory($slot);
        $control = $slot . "/custody.lock";
        $paths->canonical($control);
        $this->ordinaryPath($control, 0);
        $mask = umask(0077);
        try {
            $handle = @fopen($control, "c+b");
        } finally {
            umask($mask);
        }
        if ($handle === false) {
            throw self::unavailable();
        }
        try {
            $this->regular($handle, $control, 0);
            if (!flock($handle, LOCK_EX | LOCK_NB)) {
                throw self::unavailable();
            }
            $target = $slot . "/file.protected";
            $paths->canonical($target);
            return $work($target);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /** Validate both the path and open descriptor before reading/writing a bounded ordinary file. */
    private function ordinaryPath(string $path, int $maximum): void
    {
        clearstatcache(true, $path);
        $stat = @lstat($path);
        if (
            $stat !== false &&
            (($stat["mode"] & 0170000) !== 0100000 ||
                ($stat["mode"] & 0077) !== 0 ||
                $stat["nlink"] !== 1 ||
                (function_exists("posix_geteuid") &&
                    $stat["uid"] !== posix_geteuid()) ||
                $stat["size"] > $maximum)
        ) {
            throw self::unavailable();
        }
    }

    private function regular(mixed $handle, string $path, int $maximum): array
    {
        clearstatcache(true, $path);
        $stat = @fstat($handle);
        $named = @lstat($path);
        if (
            $stat === false ||
            $named === false ||
            $named["dev"] !== $stat["dev"] ||
            $named["ino"] !== $stat["ino"] ||
            ($stat["mode"] & 0170000) !== 0100000 ||
            ($stat["mode"] & 0077) !== 0 ||
            $stat["nlink"] !== 1 ||
            (function_exists("posix_geteuid") &&
                $stat["uid"] !== posix_geteuid()) ||
            $stat["size"] > $maximum
        ) {
            throw self::unavailable();
        }
        return $stat;
    }

    private function load(EntityId $id, string $path): FederalFile
    {
        $this->ordinaryPath($path, self::MAX_SEALED_BYTES);
        $handle = @fopen($path, "rb");
        if ($handle === false) {
            throw self::unavailable();
        }
        try {
            $stat = $this->regular($handle, $path, self::MAX_SEALED_BYTES);
            $sealed = stream_get_contents($handle, self::MAX_SEALED_BYTES + 1);
            if (
                $sealed === false ||
                strlen($sealed) !== $stat["size"] ||
                strlen($sealed) > self::MAX_SEALED_BYTES
            ) {
                throw self::unavailable();
            }
        } finally {
            fclose($handle);
        }
        $plain = $this->cipher->open($sealed);
        if (strlen($plain) > self::MAX_ENVELOPE_BYTES) {
            throw self::unavailable();
        }
        $envelope = json_decode($plain, true, 4, JSON_THROW_ON_ERROR);
        if (
            !is_array($envelope) ||
            array_keys($envelope) !== ["metadata", "body"] ||
            !is_array($envelope["metadata"]) ||
            !is_string($envelope["body"])
        ) {
            throw self::unavailable();
        }
        $m = $envelope["metadata"];
        if (
            array_keys($m) !== [
                "id",
                "protocol",
                "direction",
                "message_class",
                "mailbox",
                "external_id",
                "sha256",
                "bytes",
            ] ||
            $m["id"] !== $id->value ||
            !is_string($m["protocol"]) ||
            !is_string($m["direction"]) ||
            !is_string($m["message_class"]) ||
            !is_string($m["mailbox"]) ||
            !is_string($m["external_id"]) ||
            !is_string($m["sha256"]) ||
            !is_int($m["bytes"]) ||
            $m["bytes"] < 1 ||
            $m["bytes"] > FederalFile::MAX_BYTES
        ) {
            throw self::unavailable();
        }
        $body = base64_decode($envelope["body"], true);
        if ($body === false) {
            throw self::unavailable();
        }
        $file = new FederalFile(
            $id,
            $m["protocol"],
            $m["direction"],
            $m["message_class"],
            $m["mailbox"],
            $m["external_id"],
            $body,
        );
        if ($file->metadata() !== $m) {
            throw self::unavailable();
        }
        return $file;
    }

    private static function unavailable(): RuntimeException
    {
        return new RuntimeException(
            trans(
                "The protected federal file is unavailable, busy or needs custody review.",
            ),
        );
    }
}
