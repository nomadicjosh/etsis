<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Shared\Backup\BackupBudget;
use Domain\Shared\Backup\BackupService;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Admissions\PrivateAdmissionDocumentStorage;
use Infrastructure\Backup\LazyBackupHistory;
use Infrastructure\Backup\LocalBackupFiles;
use Infrastructure\Backup\PrivateBackupPaths;
use Infrastructure\Communications\DefuseMessageCipher;
use PHPUnit\Framework\TestCase;
use Qubus\Config\Collection;
use Tests\Support\BackupFixture;
use Tests\Support\S3DocumentFixture;

final class S3DocumentBackupTest extends TestCase
{
    public function testRealEncryptedBundleRequiresAndRestoresCloudBytesOfflineWithoutChangingTheSource(): void
    {
        $binary = getenv("ETSIS_TEST_RESTIC");
        if (!is_string($binary) || !is_executable($binary)) {
            self::markTestSkipped(
                "Set ETSIS_TEST_RESTIC to the reviewed local executable.",
            );
        }
        require_once dirname(__DIR__) . "/Support/BackupFixture.php";
        require_once dirname(__DIR__) . "/Support/S3DocumentFixture.php";
        $f = new BackupFixture($binary);
        try {
            $config = Collection::factory([]);
            $config->setConfigKey("app", [
                "crypto_key" => file_get_contents($f->project . "/.enc.key"),
            ]);
            $cipher = new DefuseMessageCipher($config);
            $root = $f->project . "/storage/app/admissions/documents";
            $aws = new S3DocumentFixture();
            $store = $aws->storage($cipher, $root);
            $app = EntityId::generate();
            $document = EntityId::generate();
            $bytes = "%PDF-1.4\nFictional encrypted cloud source.\n%%EOF";
            $store->put($app, $document, $bytes);
            $store->completeStaged($app, $document);
            $source = hash_file("sha256", $f->root . "/source.sqlite");
            $service = new BackupService(
                $f->engine,
                new LocalBackupFiles(
                    new PrivateBackupPaths($f->project . "/public"),
                    $f->root . "/work",
                    $store,
                ),
                new LazyBackupHistory(fn() => $f->anchors, $f->storage),
                $f->maintenance,
            );
            $f->engine->initialize(new BackupBudget(10, 16777216, 100));
            try {
                $service->capture(
                    $f->config->plan,
                    new BackupBudget(10, 16777216, 100),
                    true,
                );
                self::fail("A bundle omitted encrypted cloud document bytes.");
            } catch (\RuntimeException $e) {
                self::assertStringContainsString(
                    "Cache every",
                    $e->getMessage(),
                );
            }
            self::assertTrue($store->cache($app, $document));
            $captured = $service->capture(
                $f->config->plan,
                new BackupBudget(15, 16777216, 100),
                true,
            );
            $destination = $f->root . "/cloud-restore";
            self::assertSame(
                "restored",
                $service->restore(
                    $captured["snapshot"],
                    $destination,
                    $f->config->plan->scope,
                    new BackupBudget(15, 16777216, 100),
                )["status"],
            );
            $prefix = $destination . "/files" . $f->project;
            $recovered = Collection::factory([]);
            $recovered->setConfigKey("app", [
                "crypto_key" => file_get_contents($prefix . "/.enc.key"),
            ]);
            $offline = new PrivateAdmissionDocumentStorage(
                new DefuseMessageCipher($recovered),
                $prefix . "/storage/app/admissions/documents",
            );
            $aws->denyGet = true;
            $before = count($aws->calls);
            self::assertSame($bytes, $offline->read($app, $document));
            self::assertSame($before, count($aws->calls));
            self::assertSame(
                $source,
                hash_file("sha256", $f->root . "/source.sqlite"),
            );
            self::assertFileExists($destination . "/verified.json");
        } finally {
            $f->dispose();
        }
    }
}
