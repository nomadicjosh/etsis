<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Admissions\Service\AdmissionDocumentContent;
use Domain\Admissions\Service\AdmissionDocumentPolicy;
use Domain\Admissions\Service\AdmissionDocumentScanner;
use Domain\Admissions\Service\AdmissionDocumentWorker;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Admissions\PrivateAdmissionDocumentStorage;
use Infrastructure\Persistence\Repository\SqlAdmissionDocumentRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\AdmissionCaseworkFixture;

final class AdmissionDocumentCompletionTest extends TestCase
{
    private const string PDF = "%PDF-1.4\nFictional completion evidence.\n%%EOF";
    private array $roots = [];

    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/CampusFixture.php';
        require_once dirname(__DIR__) . '/Support/AdmissionCaseworkFixture.php';
    }

    protected function tearDown(): void
    {
        foreach ($this->roots as $root) {
            foreach (glob($root . '/*/*') ?: [] as $file) {
                unlink($file);
            }
            foreach (glob($root . '/*') ?: [] as $directory) {
                rmdir($directory);
            }
            if (is_dir($root)) {
                rmdir($root);
            }
        }
    }

    private function fixture(): array
    {
        $f = new AdmissionCaseworkFixture();
        $s = $f->campus->sis;
        $root = '/tmp/etsis-document-completion-' . bin2hex(random_bytes(8));
        $this->roots[] = $root;
        $storage = new PrivateAdmissionDocumentStorage($f->campus->cipher, $root);
        $policy = new AdmissionDocumentPolicy(true, 1, true);
        $documents = $f->documents($storage, $policy);
        $repo = new SqlAdmissionDocumentRepository($s->sql);
        $scanner = new class implements AdmissionDocumentScanner {
            public function scan(#[\SensitiveParameter] string $bytes): string
            {
                return 'clean';
            }
        };
        $worker = new AdmissionDocumentWorker(
            $repo,
            $s->admissions,
            $storage,
            $scanner,
            $policy,
            $f->campus->cipher,
            $s->transactions,
            $s->clock,
            $f->documentHolds()
        );
        $id = EntityId::generate();
        $documents->upload($f->application, $id, 'fictional-completion.pdf', self::PDF, false);
        $worker->run();
        return [$f, $documents, $repo, $storage, $policy, $id, $worker];
    }

    public function testUploadReceiptWithholdsTheResultIfVisibilityChangesDuringAudit(): void
    {
        [$f, , $repo, $storage, $policy, $id] = $this->fixture();
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willReturnCallback(
            static function (
                EntityId $actor,
                string $action,
                EntityId $subject,
            ) use (
                $f,
                $repo,
                $storage,
                $policy,
            ): void {
                $f->campus->sis->audit->record($actor, $action, $subject);
                self::assertSame('admissions.upload_receipt_read', $action);
                $f->documents($storage, $policy)->retain(
                    $f->application,
                    $subject,
                    (int) $repo->find($subject)['version'],
                    false,
                    visible: false,
                );
            }
        );
        $before = $this->facts($f);
        try {
            $f->documents($storage, $policy, $audit)->uploadReceipt($f->application, $id, false);
            self::fail('An upload receipt escaped after the file became private.');
        } catch (ConcurrentModificationException) {
            self::assertSame($before, $this->facts($f));
        }
    }

    public static function downloadChanges(): iterable
    {
        yield 'owner access restricted by actual staff decision' => ['restrict', false];
        yield 'staff file quarantined through actual rescan' => ['rescan', true];
        yield 'owner deadline passed during download audit' => ['expiry', false];
        yield 'protected metadata damaged during read' => ['metadata', true];
    }

    #[DataProvider('downloadChanges')]
    public function testDownloadRechecksAccessAndSourceAfterRequiredAudit(string $change, bool $staff): void
    {
        [$f, , $repo, $storage, $policy, $id] = $this->fixture();
        $s = $f->campus->sis;
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willReturnCallback(static function (
            EntityId $actor,
            string $action,
            EntityId $subject,
        ) use (
            $f,
            $repo,
            $storage,
            $policy,
            $id,
            $s,
            $change
): void {
            $s->audit->record($actor, $action, $subject);
            if ($action !== 'admissions.document_downloaded') {
                return;
            }
            $version = (int) $repo->find($id)['version'];
            match ($change) {
                'restrict' => $f->documents($storage, $policy)->retain(
                    $f->application, $id, $version, false, visible: false,
                ),
                'rescan' => $f->documents($storage, $policy)->rescan($f->application, $id, $version),
                'expiry' => $s->clock->time = $s->clock->now()->modify('+2 days'),
                'metadata' => $s->sql->update(
                    'sis_admission_documents',
                    ['protected_metadata' => 'damaged'],
                    ['id' => $id->value],
                ),
            };
        });
        $before = $this->facts($f);
        try {
            $f->documents($storage, $policy, $audit)->download($f->application, $id, $staff);
            self::fail('Private document bytes escaped after access or source changed.');
        } catch (ConcurrentModificationException | AccessDeniedException | \DomainException) {
            self::assertSame($before, $this->facts($f));
            self::assertSame(self::PDF, $storage->read($f->application, $id));
        }
    }

    public static function purgeChanges(): iterable
    {
        foreach (['case', 'person', 'cycle', 'expiry', 'receipt'] as $change) {
            yield $change => [$change];
        }
    }

    #[DataProvider('purgeChanges')]
    public function testRemovalRechecksPreservationAfterRequiredAudit(string $change): void
    {
        [$f, $documents, $repo, $storage, $policy, $id] = $this->fixture();
        $s = $f->campus->sis;
        $s->clock->time = $s->clock->now()->modify('+2 days');
        $review = $documents->reviewPurge(
            $f->application,
            $id,
            (int) $repo->find($id)['version'],
            'Fictional approved retention expiry.'
        );
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willReturnCallback(static function (
            EntityId $actor,
            string $action,
            EntityId $subject,
        ) use (
            $f,
            $repo,
            $storage,
            $id,
            $s,
            $change
): void {
            $s->audit->record($actor, $action, $subject);
            if ($action !== 'admissions.document_disposal_approved') {
                return;
            }
            if (in_array($change, ['case', 'person'], true)) {
                self::hold($f, $change);
            } elseif ($change === 'cycle') {
                self::hold($f, 'case');
                self::hold($f, 'case', 'release');
            } elseif ($change === 'expiry') {
                $s->clock->time = $s->clock->now()->modify('+20 minutes');
            } else {
                $row = $repo->find($id);
                $content = new AdmissionDocumentContent($f->campus->cipher, $storage);
                $meta = $content->metadata($row);
                $meta['receipt'] = str_repeat('0', 64);
                $repo->change($id, (int) $row['version'], $content->changes($row, [], $meta));
            }
        });
        $before = $this->facts($f);
        try {
            $f->documents($storage, $policy, $audit)->purge($f->application, $id, $review['review_token']);
            self::fail('Removal approval escaped its final preservation check.');
        } catch (ConcurrentModificationException) {
            self::assertSame($before, $this->facts($f));
            self::assertSame('ready', $repo->find($id)['status']);
            self::assertSame(self::PDF, $storage->read($f->application, $id));
        }
    }

    public function testHoldCycleAfterReviewRequiresFreshConsentWithoutInvalidatingAnAcceptedReceipt(): void
    {
        [$f, $documents, $repo, $storage, , $id, $worker] = $this->fixture();
        $s = $f->campus->sis;
        $s->clock->time = $s->clock->now()->modify('+2 days');
        $version = (int) $repo->find($id)['version'];
        $old = $documents->reviewPurge($f->application, $id, $version, '  Fictional reviewed expiry.  ');
        self::hold($f, 'case');
        self::hold($f, 'case', 'release');
        $before = $this->facts($f);
        try {
            $documents->purge($f->application, $id, $old['review_token']);
            self::fail('A pre-cycle removal review was accepted.');
        } catch (ConcurrentModificationException) {
            self::assertSame($before, $this->facts($f));
            self::assertSame(self::PDF, $storage->read($f->application, $id));
        }
        $fresh = $documents->reviewPurge($f->application, $id, $version, '  Fictional reviewed expiry.  ');
        self::assertSame('Fictional reviewed expiry.', $fresh['reason']);
        $documents->purge($f->application, $id, $fresh['review_token']);
        self::assertSame('purging', $repo->find($id)['status']);
        self::hold($f, 'person');
        $before = $this->facts($f);
        $s->clock->time = $s->clock->now()->modify('+1 day');
        $documents->purge($f->application, $id, $fresh['review_token']);
        self::assertSame($before, $this->facts($f));
        self::assertSame(0, $worker->run()['examined']);
        self::assertSame('purging', $repo->find($id)['status']);
        self::assertSame(self::PDF, $storage->read($f->application, $id));
        self::hold($f, 'person', 'release');
        self::assertSame(1, $worker->run()['removed']);
        self::assertSame('purged', $repo->find($id)['status']);
        $before = $this->facts($f);
        $documents->purge($f->application, $id, $fresh['review_token']);
        self::assertSame($before, $this->facts($f));
    }

    public function testStaffCanStillReadAnExpiredFileWhenOnlyTimeAdvancedDuringTheAudit(): void
    {
        [$f, , $repo, $storage, $policy, $id] = $this->fixture();
        $s = $f->campus->sis;
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willReturnCallback(static function (
            EntityId $actor,
            string $action,
            EntityId $subject,
        ) use ($s): void {
            $s->audit->record($actor, $action, $subject);
            $s->clock->time = $s->clock->now()->modify('+2 days');
        });
        $before = $repo->find($id);
        $result = $f->documents($storage, $policy, $audit)->download($f->application, $id, true);
        self::assertSame(self::PDF, $result['bytes']);
        self::assertSame($before, $repo->find($id));
    }

    public function testRequiredAuditFailureReturnsNoFileAndApprovesNoRemoval(): void
    {
        foreach (['download', 'purge'] as $action) {
            [$f, $documents, , $storage, $policy, $id] = $this->fixture();
            $s = $f->campus->sis;
            $s->clock->time = $s->clock->now()->modify('+2 days');
            $review = $documents->reviewPurge($f->application, $id, 3, 'Fictional reviewed expiry.');
            $audit = $this->createStub(AuditTrail::class);
            $audit->method('record')->willThrowException(
                new \RuntimeException('Fictional unavailable required audit.'),
            );
            $before = $this->facts($f);
            try {
                if ($action === 'download') {
                    $f->documents($storage, $policy, $audit)->download($f->application, $id, true);
                } else {
                    $f->documents($storage, $policy, $audit)->purge($f->application, $id, $review['review_token']);
                }
                self::fail('Required auditing was bypassed.');
            } catch (\RuntimeException $failure) {
                self::assertSame('Fictional unavailable required audit.', $failure->getMessage());
                self::assertSame($before, $this->facts($f));
                self::assertSame(self::PDF, $storage->read($f->application, $id));
            }
        }
    }

    private static function hold(AdmissionCaseworkFixture $f, string $scope, string $action = 'place'): void
    {
        $service = $f->documentHolds();
        $review = $service->review(
            $f->application,
            $scope,
            $action,
            $service->listing($f->application)['revision'],
            'Fictional preservation review.'
        );
        $service->confirm(
            $f->application,
            new EntityId($review['operation_id']),
            $scope,
            $action,
            $review['revision'],
            $review['reason'],
            $review['review_token']
        );
        self::assertSame($action === 'place', $service->blocks(
            $f->campus->sis->admissions->application($f->application)->personId,
            $f->application,
        ));
    }

    private function facts(AdmissionCaseworkFixture $f): array
    {
        $result = [];
        foreach (
            ['sis_admission_documents', 'sis_admission_document_holds', 'sis_history_events',
            'sis_history_streams', 'sis_history_operations', 'sis_audit'] as $table
        ) {
            $result[$table] = $f->campus->sis->sql->rows($table);
        }
        return $result;
    }
}
