<?php

declare(strict_types=1);

namespace Infrastructure\Admissions;

use Domain\Admissions\Service\AdmissionDocumentArchive;
use Domain\Admissions\Service\AdmissionDocumentStorage;
use Domain\Admissions\Service\AdmissionDocumentPolicy;
use Domain\Communications\Service\MessageCipher;
use Domain\Shared\Backup\BackupBudget;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Backup\PrivateBackupPaths;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Flysystem\UnixVisibility\PortableVisibilityConverter;
use RuntimeException;
use Throwable;

use function Codefy\Framework\Helpers\storage_path;
use function Codefy\Framework\Helpers\public_path;

/** Encrypted bytes and authenticated placement receipts. Existing files remain local until deliberately moved. */
final readonly class PrivateAdmissionDocumentStorage implements AdmissionDocumentStorage, AdmissionDocumentArchive
{
    private Filesystem $files;
    private string $root;
    private S3DocumentStores $stores;

    public function __construct(
        private MessageCipher $cipher,
        ?string $root = null,
        ?S3DocumentStores $stores = null,
    ) {
        $this->root = $root ?? storage_path("app/admissions/documents");
        $this->stores = $stores ?? new S3DocumentStores();
    }

    private function files(): Filesystem
    {
        if (!isset($this->files)) {
            $visibility = PortableVisibilityConverter::fromArray([
                "file" => ["public" => 0600, "private" => 0600],
                "dir" => ["public" => 0700, "private" => 0700],
            ]);
            $this->files = new Filesystem(
                new LocalFilesystemAdapter(
                    $this->root,
                    $visibility,
                    linkHandling: LocalFilesystemAdapter::DISALLOW_LINKS,
                ),
            );
        }
        return $this->files;
    }

    private function key(EntityId $application, EntityId $id): string
    {
        return $application->value . "/" . $id->value . ".protected";
    }

    private function local(string $key): string
    {
        new PrivateBackupPaths(public_path())->canonical(
            $this->root . "/" . $key,
        );
        if ($this->files()->fileSize($key) > S3DocumentStore::MAX_BYTES) {
            throw new RuntimeException(
                "This document exceeds its protected storage limit.",
            );
        }
        return $this->files()->read($key);
    }

    private function receipt(string $key, bool $pending = false): ?array
    {
        $path = $key . ($pending ? ".placement" : ".location");
        new PrivateBackupPaths(public_path())->canonical(
            $this->root . "/" . $path,
        );
        if (!$this->files()->fileExists($path)) {
            return null;
        }
        try {
            if ($this->files()->fileSize($path) > 32768) {
                throw new RuntimeException();
            }
            $r = json_decode(
                $this->cipher->open($this->files()->read($path)),
                true,
                4,
                JSON_THROW_ON_ERROR,
            );
            $keys = [
                "application_id",
                "document_id",
                "store",
                "destination_hash",
                "cipher_sha256",
                "cipher_bytes",
                "version_id",
                "remote_started",
            ];
            if (
                !is_array($r) ||
                count($r) !== count($keys) ||
                array_diff(array_keys($r), $keys) !== [] ||
                !is_string($r["application_id"]) ||
                !is_string($r["document_id"]) ||
                $this->key(
                    new EntityId($r["application_id"]),
                    new EntityId($r["document_id"]),
                ) !== $key ||
                !is_string($r["store"]) ||
                preg_match('/^[a-z][a-z0-9_-]{0,31}$/D', $r["store"]) !== 1 ||
                $r["store"] === "local" ||
                !is_string($r["destination_hash"]) ||
                preg_match('/^[a-f0-9]{64}$/D', $r["destination_hash"]) !== 1 ||
                !is_string($r["cipher_sha256"]) ||
                preg_match('/^[a-f0-9]{64}$/D', $r["cipher_sha256"]) !== 1 ||
                !is_int($r["cipher_bytes"]) ||
                $r["cipher_bytes"] < 1 ||
                $r["cipher_bytes"] > S3DocumentStore::MAX_BYTES ||
                !is_bool($r["remote_started"]) ||
                (!$pending && !$r["remote_started"]) ||
                ($pending
                    ? $r["version_id"] !== null
                    : !is_string($r["version_id"]) ||
                        $r["version_id"] === "" ||
                        $r["version_id"] === "null" ||
                        strlen($r["version_id"]) > 1024 ||
                        preg_match('/[\x00-\x20\x7f]/', $r["version_id"]))
            ) {
                throw new RuntimeException();
            }
            return $r;
        } catch (Throwable) {
            throw new RuntimeException(
                "This protected document placement needs institutional review.",
            );
        }
    }

    private function matches(
        #[\SensitiveParameter] string $sealed,
        array $r,
    ): void {
        if (
            strlen($sealed) !== $r["cipher_bytes"] ||
            !hash_equals($r["cipher_sha256"], hash("sha256", $sealed))
        ) {
            throw new RuntimeException(
                "This protected document copy needs institutional review.",
            );
        }
    }

    private function atomic(
        string $path,
        #[\SensitiveParameter] string $bytes,
    ): void {
        new PrivateBackupPaths(public_path())->canonical(
            $this->root . "/" . $path,
        );
        $temporary = $path . "." . EntityId::generate()->value . ".pending";
        try {
            $this->files()->write($temporary, $bytes, [
                "visibility" => "private",
            ]);
            $this->files()->move($temporary, $path);
        } finally {
            if ($this->files()->fileExists($temporary)) {
                $this->files()->delete($temporary);
            }
        }
    }

    private function locked(string $key, callable $operation): mixed
    {
        $path = $this->root . "/" . $key . ".lock";
        new PrivateBackupPaths(public_path())->canonical($path);
        $this->files()->createDirectory(dirname($key), [
            "visibility" => "private",
        ]);
        $previous = umask(0077);
        try {
            $lock = fopen($path, "c+b");
        } finally {
            umask($previous);
        }
        if ($lock === false) {
            throw new RuntimeException(
                "The private document operation lock is unavailable.",
            );
        }
        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                throw new RuntimeException(
                    "Another private document operation is running.",
                );
            }
            return $operation();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function cloudBytes(string $key, array $r): string
    {
        if ($this->files()->fileExists($key)) {
            try {
                $sealed = $this->local($key);
                $this->matches($sealed, $r);
                return $sealed;
            } catch (Throwable $error) {
                // A concurrent offload may remove a verified offline copy after the existence check.
                if ($this->files()->fileExists($key)) {
                    throw $error;
                }
            }
        }
        $sealed = $this->stores
            ->get($r["store"], $r["destination_hash"])
            ->read($key, $r["version_id"]);
        $this->matches($sealed, $r);
        return $sealed;
    }

    private function stage(
        string $key,
        EntityId $application,
        EntityId $id,
    ): array {
        $sealed = $this->local($key);
        if (
            strlen($this->cipher->open($sealed)) >
            AdmissionDocumentPolicy::MAX_BYTES
        ) {
            throw new RuntimeException(
                "This document exceeds its storage limit.",
            );
        }
        $r = $this->receipt($key, true);
        if ($r === null) {
            $name = $this->stores->default;
            if ($name === "local") {
                throw new RuntimeException(
                    "Select a private cloud document destination first.",
                );
            }
            $r = [
                "application_id" => $application->value,
                "document_id" => $id->value,
                "store" => $name,
                "destination_hash" => $this->stores->fingerprint($name),
                "cipher_sha256" => hash("sha256", $sealed),
                "cipher_bytes" => strlen($sealed),
                "version_id" => null,
                "remote_started" => false,
            ];
            $this->atomic(
                $key . ".placement",
                $this->cipher->seal(json_encode($r, JSON_THROW_ON_ERROR)),
            );
        }
        $this->matches($sealed, $r);
        return $r;
    }

    private function move(
        string $key,
        EntityId $application,
        EntityId $id,
    ): void {
        $r = $this->stage($key, $application, $id);
        $sealed = $this->local($key);
        $this->matches($sealed, $r);
        if (!$r["remote_started"]) {
            // Persist uncertainty before any external write, including an interrupted request.
            $r["remote_started"] = true;
            $this->atomic(
                $key . ".placement",
                $this->cipher->seal(json_encode($r, JSON_THROW_ON_ERROR)),
            );
        }
        $r["version_id"] = $this->stores
            ->get($r["store"], $r["destination_hash"])
            ->put($key, $sealed);
        $this->atomic(
            $key . ".location",
            $this->cipher->seal(json_encode($r, JSON_THROW_ON_ERROR)),
        );
        $this->files()->delete($key . ".placement");
        // The original ciphertext stays available until remote receipt and locator publication succeed.
        $this->matches($this->local($key), $r);
        $this->files()->delete($key);
    }

    private function newCloudSlot(string $key): void
    {
        foreach ([$key, $key . ".location", $key . ".placement"] as $existing) {
            if ($this->files()->fileExists($existing)) {
                return;
            }
        }
        $references = [];
        $visited = 0;
        foreach ($this->files()->listContents(dirname($key)) as $entry) {
            if (++$visited > 256) {
                throw new RuntimeException(
                    "Review the private document staging inventory before another upload.",
                );
            }
            if (
                $entry->isFile() &&
                preg_match(
                    '/^([0-9A-HJKMNP-TV-Z]{26})\.protected(?:$|\.(?!lock$))/',
                    basename($entry->path()),
                    $match,
                )
            ) {
                $references[$match[1]] = true;
                if (count($references) >= 32) {
                    throw new RuntimeException(
                        "Resolve pending private document placements before another upload.",
                    );
                }
            }
        }
    }

    public function put(
        EntityId $application,
        EntityId $id,
        #[\SensitiveParameter] string $bytes,
    ): void {
        if (
            $bytes === "" ||
            strlen($bytes) > AdmissionDocumentPolicy::MAX_BYTES
        ) {
            throw new RuntimeException(
                "This document exceeds its storage limit.",
            );
        }
        $key = $this->key($application, $id);
        new PrivateBackupPaths(public_path())->canonical(
            $this->root . "/" . $key,
        );
        $cloud =
        $this->stores->default !== "local" ||
        $this->files()->fileExists($key . ".location") ||
        $this->files()->fileExists($key . ".placement");
        $put = function () use ($application, $id, $key, $bytes, $cloud): void {
            if (
                $this->files()->fileExists($key) ||
                $this->files()->fileExists($key . ".location")
            ) {
                if (!hash_equals($this->read($application, $id), $bytes)) {
                    throw new RuntimeException(
                        "This document reference is already in use.",
                    );
                }
            } else {
                $this->files()->write($key, $this->cipher->seal($bytes), [
                    "visibility" => "private",
                ]);
            }
            if ($cloud && $this->receipt($key) === null) {
                // Upload transactions stage locally. The scanner completes placement after commit.
                $this->stage($key, $application, $id);
            }
        };
        if ($cloud) {
            // Application upload commands already hold the application's database lock.
            $this->newCloudSlot($key);
            $this->locked($key, $put);
        } else {
            $put();
        }
    }

    public function read(EntityId $application, EntityId $id): string
    {
        $key = $this->key($application, $id);
        $r = $this->receipt($key);
        if ($r === null) {
            try {
                return $this->cipher->open($this->local($key));
            } catch (Throwable $error) {
                // Placement publishes its receipt before removing the original local file.
                $r = $this->receipt($key);
                if ($this->files()->fileExists($key) || $r === null) {
                    throw $error;
                }
            }
        }
        return $this->cipher->open($this->cloudBytes($key, $r));
    }

    public function remove(EntityId $application, EntityId $id): void
    {
        $key = $this->key($application, $id);
        new PrivateBackupPaths(public_path())->canonical(
            $this->root . "/" . $key,
        );
        if (
            !$this->files()->fileExists($key . ".location") &&
            !$this->files()->fileExists($key . ".placement")
        ) {
            $this->files()->delete($key);
            return;
        }
        $this->locked($key, function () use ($key): void {
            $r = $this->receipt($key);
            $pending = $r === null ? $this->receipt($key, true) : null;
            if ($pending !== null && $pending["remote_started"]) {
                $found = $this->stores
                    ->get($pending["store"], $pending["destination_hash"])
                    ->find($key);
                if ($found !== null) {
                    $this->matches($found["bytes"], $pending);
                    $r = $pending;
                    $r["version_id"] = $found["version_id"];
                }
            }
            if ($r !== null) {
                $this->stores
                    ->get($r["store"], $r["destination_hash"])
                    ->remove($key, $r["version_id"]);
            }
            foreach ([$key, $key . ".location", $key . ".placement"] as $path) {
                $this->files()->delete($path);
            }
        });
    }

    public function completeStaged(EntityId $application, EntityId $document): bool
    {
        $key = $this->key($application, $document);
        return $this->locked($key, function () use ($application, $document, $key): bool {
            if ($this->receipt($key) !== null || $this->receipt($key, true) === null) {
                return false;
            }
            $this->move($key, $application, $document);
            return true;
        });
    }

    public function offload(EntityId $application, EntityId $document): bool
    {
        $key = $this->key($application, $document);
        return $this->locked($key, function () use (
            $application,
            $document,
            $key,
        ): bool {
            $r = $this->receipt($key);
            if ($r !== null) {
                if (!$this->files()->fileExists($key)) {
                    return false;
                }
                $this->matches($this->local($key), $r);
                $remote = $this->stores
                    ->get($r["store"], $r["destination_hash"])
                    ->read($key, $r["version_id"]);
                $this->matches($remote, $r);
                $this->files()->delete($key);
                return true;
            }
            $this->move($key, $application, $document);
            return true;
        });
    }

    public function cache(EntityId $application, EntityId $document): bool
    {
        $key = $this->key($application, $document);
        return $this->locked($key, function () use ($key): bool {
            $r = $this->receipt($key);
            if ($r === null) {
                $this->cipher->open($this->local($key));
                return false;
            }
            if ($this->files()->fileExists($key)) {
                $this->matches($this->local($key), $r);
                return false;
            }
            $sealed = $this->cloudBytes($key, $r);
            $this->cipher->open($sealed);
            $this->atomic($key, $sealed);
            return true;
        });
    }

    public function assertBackupReady(BackupBudget $budget): void
    {
        new PrivateBackupPaths(public_path())->canonical($this->root);
        if (!is_dir($this->root)) {
            return;
        }
        $count = 0;
        $receipts = 0;
        $bytes = 0;
        foreach ($this->files()->listContents("", true) as $entry) {
            $budget->remaining();
            if (++$count > $budget->files * 8 + 128) {
                throw new RuntimeException(
                    "The private document inventory exceeds its backup allowance.",
                );
            }
            $path = $entry->path();
            if (
                !$entry->isFile() ||
                (!str_ends_with($path, ".location") &&
                    !str_ends_with($path, ".placement"))
            ) {
                continue;
            }
            $pending = str_ends_with($path, ".placement");
            $key = substr(
                $path,
                0,
                -strlen($pending ? ".placement" : ".location"),
            );
            if (++$receipts > $budget->files) {
                throw new RuntimeException(
                    "The document receipt inventory exceeds its backup allowance.",
                );
            }
            $r = $this->receipt($key, $pending) ?? throw new RuntimeException();
            if (!$this->files()->fileExists($key)) {
                throw new RuntimeException(
                    "Cache every encrypted cloud document before creating a backup bundle.",
                );
            }
            $bytes += $r["cipher_bytes"];
            if ($bytes > $budget->bytes) {
                throw new RuntimeException(
                    "The encrypted document cache exceeds its backup allowance.",
                );
            }
            $this->matches($this->local($key), $r);
        }
    }
    public function __debugInfo(): array
    {
        return ['storage' => '[private encrypted document storage]'];
    }
}
