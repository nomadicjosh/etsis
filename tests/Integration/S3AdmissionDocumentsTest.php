<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Admissions\Service\AdmissionDocumentArchiveWorker;
use Domain\Admissions\Service\AdmissionDocumentContent;
use Domain\Admissions\Service\AdmissionDocumentPolicy;
use Domain\Admissions\Service\AdmissionDocumentScanner;
use Domain\Admissions\Service\AdmissionDocumentWorker;
use Domain\Shared\Backup\BackupBudget;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Admissions\PrivateAdmissionDocumentStorage;
use Infrastructure\Backup\LocalBackupFiles;
use Infrastructure\Backup\PrivateBackupPaths;
use Infrastructure\Persistence\Repository\SqlAdmissionDocumentRepository;
use PHPUnit\Framework\TestCase;
use Tests\Support\AdmissionCaseworkFixture;
use Tests\Support\S3DocumentFixture;

final class S3AdmissionDocumentsTest extends TestCase
{
    private array $roots = [];
    private const string PDF = "%PDF-1.4\nFictional application transcript.\n%%EOF";

    private function fixture(bool $cloud = true, string $verdict = "clean"): array
    {
        require_once dirname(__DIR__) . "/Support/CampusFixture.php";
        require_once dirname(__DIR__) . "/Support/AdmissionCaseworkFixture.php";
        require_once dirname(__DIR__) . "/Support/S3DocumentFixture.php";
        $f = new AdmissionCaseworkFixture();
        $s = $f->campus->sis;
        $root = "/tmp/etsis-s3-workflow-" . bin2hex(random_bytes(8));
        mkdir($root, 0700);
        $this->roots[] = $root;
        $aws = new S3DocumentFixture();
        $storage = $aws->storage(
            $f->campus->cipher,
            $root,
            $cloud ? "primary" : "local",
        );
        $repo = new SqlAdmissionDocumentRepository($s->sql);
        $worker = new AdmissionDocumentWorker(
            $repo,
            $s->admissions,
            $storage,
            new class ($verdict) implements AdmissionDocumentScanner {
                public function __construct(private readonly string $verdict)
                {
                }

                public function scan(string $bytes): string
                {
                    return $this->verdict;
                }
            },
            new AdmissionDocumentPolicy(true, 365, true),
            $f->campus->cipher,
            $s->transactions,
            $s->clock,
            $f->documentHolds(),
            $storage,
        );
        return [$f, $storage, $aws, $repo, $worker, $root];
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

    public function testCloudUploadStillRequiresScanOwnershipAndExplicitSharingAndPreservesProtectedFacts(): void
    {
        [$f, $storage, $aws, $repo, $worker] = $this->fixture();
        $s = $f->campus->sis;
        $service = $f->documents($storage);
        $id = EntityId::generate();
        $events = \EventStoreFixture::historyDigest($s->sql);
        $service->upload(
            $f->application,
            $id,
            "fictional-private.pdf",
            self::PDF,
            true,
        );
        self::assertSame("quarantined", $repo->find($id)["status"]);
        self::assertSame([], $aws->calls);
        $aws->beforeRequest = static function () use ($s): void {
            self::assertFalse($s->sql->inTransaction(), "Cloud placement held a database transaction.");
        };
        $result = $worker->run(1);
        self::assertSame(1, $result["ready"]);
        self::assertArrayNotHasKey("archive_pending", $result);
        self::assertSame(1, $aws->sequence);
        $aws->beforeRequest = null;
        self::assertSame(
            self::PDF,
            $service->download($f->application, $id, true)["bytes"],
        );
        $s->access->staff = false;
        $s->access->actor = $s->admissions->person(
            $s->admissions->application($f->application)->personId,
        )->ownerUserId;
        self::assertSame(
            [],
            $service->listing($f->application, false)["items"],
        );
        try {
            $service->download($f->application, $id, false);
            self::fail("An internal cloud document was exposed.");
        } catch (AccessDeniedException) {
            self::assertSame(
                $events,
                \EventStoreFixture::historyDigest($s->sql),
            );
        }
        self::assertStringNotContainsString(
            "fictional-private.pdf",
            json_encode($aws->calls, JSON_THROW_ON_ERROR),
        );
        self::assertStringNotContainsString(
            "bucket",
            json_encode(
                $service->listing($f->application, false),
                JSON_THROW_ON_ERROR,
            ),
        );
    }

    public function testCloudFailureAfterCleanScanPreservesReadyLocalAccessUntilExplicitRetry(): void
    {
        [$f, $storage, $aws, $repo, $worker, $root] = $this->fixture();
        $id = EntityId::generate();
        $service = $f->documents($storage);
        $service->upload($f->application, $id, "fictional.pdf", self::PDF, true);
        $aws->public = true;
        $result = $worker->run(1);
        self::assertSame(1, $result["ready"]);
        self::assertSame(1, $result["archive_pending"]);
        self::assertSame("ready", $repo->find($id)["status"]);
        self::assertSame(self::PDF, $service->download($f->application, $id, true)["bytes"]);
        $original = $repo->find($id);
        $aws->public = false;
        $archive = new AdmissionDocumentArchiveWorker(
            $repo,
            new AdmissionDocumentContent($f->campus->cipher, $storage),
            $storage,
        );
        self::assertSame(1, $archive->run("offload")["changed"]);
        self::assertSame($original, $repo->find($id));
        self::assertFileDoesNotExist($root . "/" . $f->application->value . "/" . $id->value . ".protected");
        self::assertSame(self::PDF, $service->download($f->application, $id, true)["bytes"]);
    }

    public function testInfectedOrUncertainScansNeverSendQuarantinedBytesToCloud(): void
    {
        foreach (["infected" => "rejected", "unavailable" => "quarantined"] as $verdict => $status) {
            [$f, $storage, $aws, $repo, $worker] = $this->fixture(verdict: $verdict);
            $id = EntityId::generate();
            $f->documents($storage)->upload($f->application, $id, "fictional.pdf", self::PDF, true);
            $worker->run(1);
            self::assertSame($status, $repo->find($id)["status"]);
            self::assertSame([], $aws->calls);
            self::assertSame(self::PDF, $storage->read($f->application, $id));
        }
    }

    public function testFailedRequiredAuditRollsBackCloudStagingWithoutExternalCalls(): void
    {
        [$f, $storage, $aws, $repo, , $root] = $this->fixture();
        $id = EntityId::generate();
        $audit = $this->createMock(\Domain\Audit\Repository\AuditTrail::class);
        $audit->expects(self::once())->method("record")->willThrowException(
            new \RuntimeException("Fictional required upload audit failure."),
        );
        try {
            $f->documents($storage, audit: $audit)->upload($f->application, $id, "fictional.pdf", self::PDF, true);
            self::fail("An unaudited cloud upload committed.");
        } catch (\RuntimeException $e) {
            self::assertSame("Fictional required upload audit failure.", $e->getMessage());
        }
        self::assertNull($repo->find($id));
        self::assertSame([], $aws->calls);
        $key = $root . "/" . $f->application->value . "/" . $id->value . ".protected";
        self::assertFileDoesNotExist($key);
        self::assertFileDoesNotExist($key . ".placement");
    }

    public function testBoundedOffloadAndCacheNeverRewriteRowsEventsRetentionOrOriginalMetadata(): void
    {
        [$f, $local, $aws, $repo, $scanner, $root] = $this->fixture(false);
        $s = $f->campus->sis;
        $id = EntityId::generate();
        $f->documents($local)->upload(
            $f->application,
            $id,
            "fictional.pdf",
            self::PDF,
            true,
        );
        $scanner->run(1);
        $before = $repo->find($id);
        $events = \EventStoreFixture::historyDigest($s->sql);
        $cloud = $aws->storage($f->campus->cipher, $root);
        $archive = new AdmissionDocumentArchiveWorker(
            $repo,
            new AdmissionDocumentContent($f->campus->cipher, $cloud),
            $cloud,
        );
        self::assertSame(1, $archive->run("offload")["changed"]);
        self::assertSame($before, $repo->find($id));
        self::assertSame($events, \EventStoreFixture::historyDigest($s->sql));
        self::assertSame(
            self::PDF,
            $f->documents($cloud)->download($f->application, $id, true)[
                "bytes"
            ],
        );
        $backup = new LocalBackupFiles(
            new PrivateBackupPaths($root . "/public"),
            $root,
            $cloud,
        );
        try {
            $backup->inventory([$root], new BackupBudget(3, 1048576, 100));
            self::fail("The backup omitted an offloaded document.");
        } catch (\RuntimeException $e) {
            self::assertStringContainsString("Cache every", $e->getMessage());
        }
        self::assertSame(1, $archive->run("cache")["changed"]);
        $inventory = $backup->inventory(
            [$root],
            new BackupBudget(3, 1048576, 100),
        );
        self::assertNotEmpty($inventory);
        $offline = new PrivateAdmissionDocumentStorage(
            $f->campus->cipher,
            $root,
        );
        $aws->denyGet = true;
        self::assertSame(
            self::PDF,
            $f->documents($offline)->download($f->application, $id, true)[
                "bytes"
            ],
        );
        self::assertSame($before, $repo->find($id));
    }

    public function testDeniedRemoteDisposalStaysPendingAndHoldsStillProtectTheOriginalVersion(): void
    {
        [$f, $storage, $aws, $repo, $worker] = $this->fixture();
        $s = $f->campus->sis;
        $service = $f->documents($storage);
        $id = EntityId::generate();
        $service->upload(
            $f->application,
            $id,
            "fictional.pdf",
            self::PDF,
            true,
        );
        $worker->run(1);
        $s->clock->time = new \DateTimeImmutable(
            $repo->find($id)["expires_at"],
        )->modify("+1 day");
        $v = (int) $repo->find($id)["version"];
        $service->retain($f->application, $id, $v, true);
        try {
            $service->reviewPurge(
                $f->application,
                $id,
                $v + 1,
                "Fictional held evidence.",
            );
            self::fail("A cloud file hold was bypassed.");
        } catch (\Domain\Shared\Exception\ConcurrentModificationException) {
            self::assertNotEmpty($aws->current);
        }
        $service->retain($f->application, $id, $v + 1, false);
        $r = $service->reviewPurge(
            $f->application,
            $id,
            $v + 2,
            "Fictional reviewed retention end.",
        );
        $service->purge($f->application, $id, $r["review_token"]);
        $aws->denyDelete = true;
        self::assertSame(1, $worker->run(1)["pending"]);
        self::assertSame("purging", $repo->find($id)["status"]);
        self::assertNotEmpty($aws->current);
        $aws->denyDelete = false;
        self::assertSame(1, $worker->run(1)["removed"]);
        self::assertSame("purged", $repo->find($id)["status"]);
        self::assertSame([], $aws->current);
    }

    public function testUnscannedFilesAreNotOffloadedAndChangedBytesCannotBeArchived(): void
    {
        [$f, $local, $aws, $repo, $scanner, $root] = $this->fixture(false);
        $id = EntityId::generate();
        $f->documents($local)->upload(
            $f->application,
            $id,
            "fictional.pdf",
            self::PDF,
            true,
        );
        $cloud = $aws->storage($f->campus->cipher, $root);
        $archive = new AdmissionDocumentArchiveWorker(
            $repo,
            new AdmissionDocumentContent($f->campus->cipher, $cloud),
            $cloud,
        );
        self::assertSame(1, $archive->run("offload")["skipped"]);
        self::assertSame([], $aws->calls);
        $scanner->run(1);
        file_put_contents(
            $root .
                "/" .
                $f->application->value .
                "/" .
                $id->value .
                ".protected",
            $f->campus->cipher->seal("Changed fictional bytes"),
        );
        self::assertSame(1, $archive->run("offload")["pending"]);
        self::assertSame([], $aws->objects);
    }
}
