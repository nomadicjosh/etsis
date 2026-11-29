<?php

declare(strict_types=1);

namespace Tests\Unit;

use Defuse\Crypto\Key;
use Domain\Shared\Backup\BackupBudget;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Admissions\PrivateAdmissionDocumentStorage;
use Infrastructure\Admissions\S3DocumentStores;
use Infrastructure\Communications\DefuseMessageCipher;
use PHPUnit\Framework\TestCase;
use Qubus\Config\Collection;
use Tests\Support\S3DocumentFixture;

final class S3DocumentStorageTest extends TestCase
{
    private array $roots = [];
    private const string BYTES = "%PDF-1.4\nFictional private document.\n%%EOF";

    private function fixture(): array
    {
        require_once dirname(__DIR__) . "/Support/S3DocumentFixture.php";
        $root = "/tmp/etsis-s3-doc-tests-" . bin2hex(random_bytes(8));
        mkdir($root, 0700);
        $this->roots[] = $root;
        $config = Collection::factory([]);
        $config->setConfigKey("app", [
            "crypto_key" => Key::createNewRandomKey()->saveToAsciiSafeString(),
        ]);
        $cipher = new DefuseMessageCipher($config);
        $aws = new S3DocumentFixture();
        return [
            $aws,
            $aws->storage($cipher, $root),
            $cipher,
            $root,
            EntityId::generate(),
            EntityId::generate(),
        ];
    }

    protected function tearDown(): void
    {
        foreach ($this->roots as $root) {
            foreach (
                new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator(
                        $root,
                        \FilesystemIterator::SKIP_DOTS,
                    ),
                    \RecursiveIteratorIterator::CHILD_FIRST,
                ) as $f
            ) {
                if ($f->isLink() || !$f->isDir()) {
                    unlink($f->getPathname());
                } else {
                    rmdir($f->getPathname());
                }
            }
            rmdir($root);
        }
    }

    private function budget(): BackupBudget
    {
        return new BackupBudget(3, 1048576, 100);
    }

    private function uploaded(PrivateAdmissionDocumentStorage $storage, EntityId $app, EntityId $id): void
    {
        $storage->put($app, $id, self::BYTES);
        $storage->completeStaged($app, $id);
    }

    public function testMaximumAllowedDocumentCanBePlacedAndReadWithinTheBoundedRunner(): void
    {
        [$aws, $storage, , , $app, $id] = $this->fixture();
        $bytes = str_pad(self::BYTES, \Domain\Admissions\Service\AdmissionDocumentPolicy::MAX_BYTES, "x");
        $expected = hash("sha256", $bytes);
        $storage->put($app, $id, $bytes);
        unset($bytes);
        self::assertTrue($storage->completeStaged($app, $id));
        self::assertSame($expected, hash("sha256", $storage->read($app, $id)));
        self::assertSame(1, $aws->sequence);
    }

    public function testCloudSelectionStagesLocallyAndRollbackNeedsNoAwsRequest(): void
    {
        [$aws, $storage, , $root, $app, $id] = $this->fixture();
        $storage->put($app, $id, self::BYTES);
        self::assertSame([], $aws->calls);
        self::assertSame(self::BYTES, $storage->read($app, $id));
        $storage->assertBackupReady($this->budget());
        $key = $root . "/" . $app->value . "/" . $id->value . ".protected";
        self::assertFileExists($key . ".placement");
        $storage->remove($app, $id);
        self::assertSame([], $aws->calls);
        self::assertFileDoesNotExist($key);
        self::assertFileDoesNotExist($key . ".placement");
        self::assertFalse($storage->completeStaged($app, $id));
    }

    public function testEncryptedVersionIsPinnedAcrossDefaultAndCurrentObjectChanges(): void
    {
        [$aws, $storage, $cipher, $root, $app, $id] = $this->fixture();
        $this->uploaded($storage, $app, $id);
        $key = $app->value . "/" . $id->value . ".protected";
        self::assertFileDoesNotExist($root . "/" . $key);
        self::assertFileExists($root . "/" . $key . ".location");
        self::assertSame(
            0600,
            fileperms($root . "/" . $key . ".location") & 0777,
        );
        $remote = array_key_first($aws->objects);
        $version = $aws->current[$remote];
        self::assertStringNotContainsString(
            self::BYTES,
            $aws->objects[$remote][$version]["Body"],
        );
        self::assertSame(
            self::BYTES,
            $cipher->open($aws->objects[$remote][$version]["Body"]),
        );
        $aws->objects[$remote]["later-version"] = [
            "Body" => "Hostile replacement",
            "ServerSideEncryption" => "AES256",
        ];
        $aws->current[$remote] = "later-version";
        $later = $aws->storage($cipher, $root, "later");
        self::assertSame(self::BYTES, $later->read($app, $id));
        self::assertSame(
            $version,
            $aws->calls[array_key_last($aws->calls)]["version"],
        );
        $this->uploaded($later, $app, $id);
        self::assertSame(1, $aws->sequence);
        self::assertSame(
            "*",
            array_values(
                array_filter(
                    $aws->calls,
                    static fn(array $c): bool => $c["operation"] ===
                        "PutObject",
                ),
            )[0]["if_none_match"],
        );
        self::assertTrue(
            array_all(
                $aws->calls,
                static fn(array $c): bool => $c["owner"] === "123456789012",
            ),
        );
        $later->remove($app, $id);
        self::assertArrayNotHasKey($version, $aws->objects[$remote]);
        self::assertArrayHasKey("later-version", $aws->objects[$remote]);
        self::assertFileDoesNotExist($root . "/" . $key . ".location");
    }

    public function testEarlierLocalCiphertextIsMovedExactlyAndOfflineRecoveryNeedsNoAwsConnection(): void
    {
        [$aws, $cloud, $cipher, $root, $app, $id] = $this->fixture();
        $local = new PrivateAdmissionDocumentStorage($cipher, $root);
        $local->put($app, $id, self::BYTES);
        $key = $app->value . "/" . $id->value . ".protected";
        $original = file_get_contents($root . "/" . $key);
        self::assertSame(self::BYTES, $cloud->read($app, $id));
        self::assertSame([], $aws->calls);
        self::assertTrue($cloud->offload($app, $id));
        self::assertFalse($cloud->offload($app, $id));
        $remote = array_key_first($aws->objects);
        self::assertSame(
            $original,
            $aws->objects[$remote][$aws->current[$remote]]["Body"],
        );
        try {
            $cloud->assertBackupReady($this->budget());
            self::fail("An incomplete cloud backup was accepted.");
        } catch (\RuntimeException $e) {
            self::assertStringContainsString("Cache every", $e->getMessage());
        }
        self::assertTrue($cloud->cache($app, $id));
        self::assertFalse($cloud->cache($app, $id));
        $cloud->assertBackupReady($this->budget());
        self::assertSame($original, file_get_contents($root . "/" . $key));
        $before = count($aws->calls);
        self::assertSame(self::BYTES, $local->read($app, $id));
        $local->assertBackupReady($this->budget());
        self::assertSame($before, count($aws->calls));
    }

    public function testUncertainPlacementResumesOriginalDestinationAndCiphertext(): void
    {
        [$aws, $storage, $cipher, $root, $app, $id] = $this->fixture();
        $aws->ambiguousPut = true;
        $aws->denyGet = true;
        try {
            $this->uploaded($storage, $app, $id);
            self::fail("An unverified uncertain write was accepted.");
        } catch (\RuntimeException $e) {
            self::assertStringNotContainsString("UPSTREAM", (string) $e);
        }
        $key = $app->value . "/" . $id->value . ".protected";
        self::assertFileExists($root . "/" . $key . ".placement");
        $original = file_get_contents($root . "/" . $key);
        $aws->denyGet = false;
        $changed = $aws->storage($cipher, $root, "later");
        $this->uploaded($changed, $app, $id);
        self::assertSame(1, $aws->sequence);
        self::assertFileDoesNotExist($root . "/" . $key . ".placement");
        self::assertSame(self::BYTES, $changed->read($app, $id));
        self::assertSame(
            $original,
            $aws->objects[array_key_first($aws->objects)][
                "fictional-version-1"
            ]["Body"],
        );
        self::assertTrue(
            array_all(
                $aws->calls,
                static fn(array $c): bool => $c["bucket"] ===
                    "fictional-private-documents",
            ),
        );
    }

    public function testPublicOrUnversionedBucketsCannotReceiveAnUpload(): void
    {
        foreach (["public", "versioned"] as $flag) {
            [$aws, $storage, , , $app, $id] = $this->fixture();
            $aws->{$flag} = $flag === "public";
            try {
                $this->uploaded($storage, $app, $id);
                self::fail("Unqualified storage received an upload.");
            } catch (\RuntimeException) {
                self::assertSame([], $aws->objects);
            }
        }
    }

    public function testVersionEncryptionLengthAndCiphertextSubstitutionFailClosed(): void
    {
        foreach (
            ["wrongVersion", "wrongEncryption", "oversized", "bytes"] as $flag
        ) {
            [$aws, $storage, , , $app, $id] = $this->fixture();
            $this->uploaded($storage, $app, $id);
            if ($flag === "bytes") {
                $key = array_key_first($aws->objects);
                $aws->objects[$key][$aws->current[$key]]["Body"] =
                "Substituted encrypted bytes";
            } else {
                $aws->{$flag} = true;
            }
            try {
                $storage->read($app, $id);
                self::fail("Invalid encrypted data was exposed.");
            } catch (\RuntimeException $e) {
                self::assertStringNotContainsString(
                    "UPSTREAM",
                    $e->getMessage(),
                );
            }
        }
    }

    public function testDeniedDeletionKeepsOriginalPlacementUntilExactVersionRemovalIsConfirmed(): void
    {
        [$aws, $storage, , $root, $app, $id] = $this->fixture();
        $this->uploaded($storage, $app, $id);
        $key = $app->value . "/" . $id->value . ".protected";
        $aws->denyDelete = true;
        try {
            $storage->remove($app, $id);
            self::fail("Denied deletion was reported complete.");
        } catch (\RuntimeException) {
            self::assertFileExists($root . "/" . $key . ".location");
            self::assertSame(self::BYTES, $storage->read($app, $id));
        }
        $aws->denyDelete = false;
        $storage->remove($app, $id);
        $storage->remove($app, $id);
        self::assertFileDoesNotExist($root . "/" . $key . ".location");
    }

    public function testChangedDestinationAndCopiedLocatorAreRejectedBeforeWrongObjectAccess(): void
    {
        [$aws, $storage, $cipher, $root, $app, $id] = $this->fixture();
        $this->uploaded($storage, $app, $id);
        $aws->stores["primary"]["prefix"] = "changed-prefix";
        $wrong = $aws->storage($cipher, $root);
        $before = count($aws->calls);
        try {
            $wrong->read($app, $id);
            self::fail("A retargeted destination was used.");
        } catch (\RuntimeException) {
            self::assertSame($before, count($aws->calls));
        }
        $other = EntityId::generate();
        $a = $root . "/" . $app->value . "/";
        copy(
            $a . $id->value . ".protected.location",
            $a . $other->value . ".protected.location",
        );
        try {
            $storage->read($app, $other);
            self::fail("A locator was rebound to another document.");
        } catch (\RuntimeException) {
            self::assertSame($before, count($aws->calls));
        }
    }

    public function testKmsEncryptionAndS3VersionedReadsRemainPinnedAfterVersioningIsSuspended(): void
    {
        [$aws, , $cipher, $root, $app, $id] = $this->fixture();
        $aws->stores["primary"]["encryption"] = "aws:kms";
        $aws->stores["primary"]["kms_key"] =
        "arn:aws:kms:us-east-1:123456789012:key/12345678-1234-1234-1234-123456789012";
        $storage = $aws->storage($cipher, $root);
        $this->uploaded($storage, $app, $id);
        $aws->versioned = false;
        self::assertSame(self::BYTES, $storage->read($app, $id));
        self::assertSame(
            "aws:kms",
            array_values(
                array_filter(
                    $aws->calls,
                    static fn(array $c): bool => $c["operation"] ===
                        "PutObject",
                ),
            )[0]["sse"],
        );
    }

    public function testUnknownPlacementCanBeRemovedWithoutRecreatingAnObject(): void
    {
        [$aws, $storage, , $root, $app, $id] = $this->fixture();
        $aws->ambiguousPut = true;
        $aws->denyGet = true;
        try {
            $this->uploaded($storage, $app, $id);
        } catch (\RuntimeException) {
        }
        $aws->denyGet = false;
        $before = count(
            array_filter(
                $aws->calls,
                static fn(array $c): bool => $c["operation"] === "PutObject",
            ),
        );
        $storage->remove($app, $id);
        self::assertSame(
            $before,
            count(
                array_filter(
                    $aws->calls,
                    static fn(array $c): bool => $c["operation"] ===
                        "PutObject",
                ),
            ),
        );
        self::assertSame([], $aws->current);
        self::assertFileDoesNotExist(
            $root .
                "/" .
                $app->value .
                "/" .
                $id->value .
                ".protected.placement",
        );
    }

    public function testCorruptOfflineCopyAndSymlinkedRootCannotPassBackupOrStorageGuards(): void
    {
        [$aws, $storage, $cipher, $root, $app, $id] = $this->fixture();
        $this->uploaded($storage, $app, $id);
        $storage->cache($app, $id);
        file_put_contents(
            $root . "/" . $app->value . "/" . $id->value . ".protected",
            "Changed encrypted cache",
        );
        try {
            $storage->assertBackupReady($this->budget());
            self::fail("A changed cache passed backup qualification.");
        } catch (\RuntimeException) {
            self::assertTrue(true);
        }
        symlink($root, $root . "-link");
        try {
            $linked = new PrivateAdmissionDocumentStorage(
                $cipher,
                $root . "-link",
            );
            $linked->put($app, EntityId::generate(), self::BYTES);
            self::fail("A symbolic storage root was followed.");
        } catch (\RuntimeException) {
            self::assertTrue(true);
        } finally {
            unlink($root . "-link");
        }
    }

    public function testUnacceptedPlacementsCannotGrowWithoutAStagingBound(): void
    {
        [$aws, $storage, , $root, $app] = $this->fixture();
        mkdir($root . "/" . $app->value, 0700);
        for ($n = 0; $n < 32; $n++) {
            file_put_contents(
                $root .
                    "/" .
                    $app->value .
                    "/" .
                    EntityId::generate()->value .
                    ".protected",
                "Fictional staging",
            );
        }
        $id = EntityId::generate();
        try {
            $this->uploaded($storage, $app, $id);
            self::fail("Unbounded failed-upload staging was admitted.");
        } catch (\RuntimeException $e) {
            self::assertStringContainsString(
                "Resolve pending",
                $e->getMessage(),
            );
            self::assertSame([], $aws->calls);
            self::assertFileDoesNotExist(
                $root .
                    "/" .
                    $app->value .
                    "/" .
                    $id->value .
                    ".protected.lock",
            );
        }
    }

    public function testConcurrentFileOperationCannotPublishOrDeleteThroughAnotherLock(): void
    {
        [$aws, $cloud, $cipher, $root, $app, $id] = $this->fixture();
        new PrivateAdmissionDocumentStorage($cipher, $root)->put(
            $app,
            $id,
            self::BYTES,
        );
        $lock = fopen(
            $root . "/" . $app->value . "/" . $id->value . ".protected.lock",
            "c+b",
        );
        flock($lock, LOCK_EX);
        try {
            $cloud->offload($app, $id);
            self::fail("A concurrent placement bypassed its file lock.");
        } catch (\RuntimeException $e) {
            self::assertStringContainsString(
                "Another private",
                $e->getMessage(),
            );
            self::assertSame([], $aws->calls);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        self::assertTrue($cloud->offload($app, $id));
    }

    public function testInvalidEndpointsAndSettingsCannotReachTheAwsFactory(): void
    {
        [$aws] = $this->fixture();
        foreach (
            [
                ["endpoint" => "http://127.0.0.1"],
                ["bucket" => "../private"],
                ["prefix" => "../escape"],
                ["owner" => "invalid"],
                ["encryption" => "none"],
                ["kms_key" => "unapproved-key"],
            ] as $change
        ) {
            $definitions = $aws->stores;
            $definitions["primary"] = array_replace(
                $definitions["primary"],
                $change,
            );
            try {
                new S3DocumentStores(
                    ["default" => "primary", "stores" => $definitions],
                    static fn() => self::fail("AWS factory reached."),
                );
                self::fail("Unsafe cloud configuration accepted.");
            } catch (\RuntimeException) {
                self::assertTrue(true);
            }
        }
    }
}
