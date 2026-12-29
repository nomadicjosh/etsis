<?php

declare(strict_types=1);

namespace Tests\Integration;

use DateTimeImmutable;
use Domain\Admissions\Service\AdmissionDocumentContent;
use Domain\Admissions\Service\AdmissionDocumentPolicy;
use Domain\Admissions\Service\AdmissionDocumentScanner;
use Domain\Admissions\Service\AdmissionDocumentService;
use Domain\Admissions\Service\AdmissionDocumentWorker;
use Domain\Admissions\Service\AdmissionEvidenceService;
use Domain\Admissions\Service\DocumentRetentionReview;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Admissions\PrivateAdmissionDocumentStorage;
use Infrastructure\Persistence\Repository\SqlAdmissionDocumentRepository;
use Infrastructure\Persistence\Repository\SqlDocumentRetentionReviewRepository;
use PHPUnit\Framework\TestCase;
use Qubus\Expressive\Migration\Adapter\DbalMigrationAdapter;
use Tests\Support\AdmissionCaseworkFixture;

/**
 * Uploaded documents are listed for review after the institution's retention period, removed only after a reviewed
 * approval through the existing document disposal, and never while the person has an open application, is enrolled,
 * or the file is held, used as decision evidence or still within its own deadline.
 */
final class DocumentRetentionReviewTest extends TestCase
{
    private const string QUEUE = 'sis_document_retention_queue';
    private const string DECISIONS = 'sis_document_retention_decisions';
    private const string PDF = "%PDF-1.4\nFictional retained document.\n%%EOF";
    /** @var list<string> */
    private array $roots = [];

    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/CampusFixture.php';
        require_once dirname(__DIR__) . '/Support/AdmissionCaseworkFixture.php';
        require_once dirname(__DIR__, 2) . '/database/migrations/20261229000004_CreateSisDocumentRetentionReview.php';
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

    public function testANeverEnrolledApplicantIsMeasuredFromTheDecisionAndAnOpenApplicationIsNeverListed(): void
    {
        $t = $this->fixture();
        $this->upload($t);
        $this->decide($t, '2026-09-01');
        $review = $this->review($t);
        $this->at($t, '2029-08-31');
        self::assertSame(['examined' => 1, 'queued' => 0, 'removed' => 0, 'wrapped' => true], $review->scan(50));
        self::assertSame([], $t->sql()->rows(self::QUEUE));
        $this->at($t, '2029-09-01');
        self::assertSame(1, $review->scan(50)['queued']);
        $row = $t->sql()->one(self::QUEUE, ['person_id' => $t->person->value]);
        self::assertSame(['pending', 'applicant', '2026-09-01', null, '2026-08-10', '2029-09-01'], [$row['state'],
            $row['basis'], $row['decided_on'], $row['last_enrolled_on'], $row['latest_upload_on'],
            $row['eligible_on']]);
        self::assertSame([1, 1], [(int) $row['documents'], (int) $row['removable']]);

        // A new application still awaiting a decision keeps every document and removes the listing.
        $t->f->campus->sis->legacyApplication($t->person, $t->f->campus->sis->program, $t->f->campus->sis->term);
        self::assertSame('open', $review->evaluate($t->person, '2029-09-01', ['applicant_years' => 3,
            'student_years' => 5])['why']);
        self::assertSame(1, $review->scan(50)['removed']);
        self::assertSame([], $t->sql()->rows(self::QUEUE));
    }

    public function testAStudentIsMeasuredFromTheLastEnrollmentAndIsNeverListedWhileEnrolled(): void
    {
        $t = $this->fixture();
        $this->upload($t);
        $this->decide($t, '2026-08-15', true);
        $student = $this->student($t);
        $this->enroll($t, $student, '2027-05-15', 'A');
        $review = $this->review($t);
        $this->at($t, '2032-05-14');
        $review->scan(50);
        self::assertSame([], $t->sql()->rows(self::QUEUE));
        $this->at($t, '2032-05-15');
        $review->scan(50);
        $row = $t->sql()->one(self::QUEUE, ['person_id' => $t->person->value]);
        self::assertSame(['student', '2027-05-15', '2026-08-15', '2032-05-15'], [$row['basis'],
            $row['last_enrolled_on'], $row['decided_on'], $row['eligible_on']]);

        // Enrolled again in a term that has not ended: the listing is removed.
        $this->enroll($t, $student, '2032-12-15', 'N');
        self::assertSame('enrolled', $review->evaluate($t->person, '2032-05-15', ['applicant_years' => 3,
            'student_years' => 5])['why']);
        self::assertSame(1, $review->scan(50)['removed']);
        self::assertSame([], $t->sql()->rows(self::QUEUE));
    }

    public function testApprovedRemovalDisposesOnlyRemovableFilesAndTheWorkerDeletesTheirBytes(): void
    {
        $t = $this->fixture();
        $removable = $this->upload($t);
        $held = $this->upload($t);
        $evidence = $this->upload($t);
        $t->documents->retain($t->f->application, $held, (int) $t->repo->find($held)['version'], true);
        $this->decide($t, '2026-09-01', false, [$evidence]);
        $review = $this->review($t);
        $this->at($t, '2029-10-01');
        $review->scan(50);
        $row = $t->sql()->one(self::QUEUE, ['person_id' => $t->person->value]);
        self::assertSame([3, 1], [(int) $row['documents'], (int) $row['removable']]);
        $history = $t->sql()->rows('sis_history_events');
        $reason = 'Fictional: past the approved document retention period.';
        $reviewed = $review->review(new EntityId($row['id']), 1, 'dispose', $reason);
        self::assertSame('ready', $t->repo->find($removable)['status']);
        $operation = new EntityId($reviewed['operation_id']);
        $review->confirm(new EntityId($row['id']), 1, 'dispose', $reason, $operation, $reviewed['review_token']);
        // A retry of the same operation is accepted once and changes nothing more.
        $review->confirm(new EntityId($row['id']), 1, 'dispose', $reason, $operation, $reviewed['review_token']);
        self::assertSame(['purging', 'ready', 'ready'], array_map(
            fn (EntityId $id): string => $t->repo->find($id)['status'],
            [$removable, $held, $evidence],
        ));
        $tombstone = $t->content->metadata($t->repo->find($removable));
        self::assertArrayNotHasKey('name', $tombstone);
        self::assertSame($operation->value, $tombstone['retention_review']);
        self::assertSame(1, $t->worker->run(3)['removed']);
        self::assertSame('purged', $t->repo->find($removable)['status']);
        self::assertFileDoesNotExist($t->root . '/' . $t->f->application->value . '/' . $removable->value . '.protected');
        self::assertSame(self::PDF, $t->storage->read($t->f->application, $held));
        self::assertSame(self::PDF, $t->storage->read($t->f->application, $evidence));
        self::assertSame($history, $t->sql()->rows('sis_history_events'));
        $decision = $t->sql()->one(self::DECISIONS, ['id' => $operation->value]);
        self::assertSame(['dispose', 'applicant', 3, 1, 3, 5], [$decision['action'], $decision['basis'],
            (int) $decision['documents'], (int) $decision['removed'], (int) $decision['applicant_years'],
            (int) $decision['student_years']]);
        $stored = json_encode([$t->sql()->rows(self::DECISIONS), $t->sql()->rows(self::QUEUE),
            $t->sql()->rows('sis_audit')], JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('past the approved', $stored);
        self::assertStringNotContainsString('fictional-file', $stored);
        self::assertSame('disposed', $t->sql()->one(self::QUEUE, ['id' => $row['id']])['state']);
        self::assertSame(
            ['admissions.document_retention_reviewed', 'admissions.documents_retention_disposed'],
            array_values(array_filter(
                array_column($t->f->campus->sis->audit->forSubject($t->person), 'action'),
                static fn (string $a): bool => str_contains($a, 'retention'),
            )),
        );
        self::assertContains(
            'admissions.document_disposal_approved',
            array_column($t->f->campus->sis->audit->forSubject($removable), 'action'),
        );
        self::assertNotContains(
            'admissions.document_disposal_approved',
            array_column($t->f->campus->sis->audit->forSubject($held), 'action'),
        );

        // The held and evidence files stay protected, so the person is not listed again.
        $review->scan(50);
        self::assertSame('disposed', $t->sql()->one(self::QUEUE, ['id' => $row['id']])['state']);
    }

    public function testALaterFileDeadlineOrACaseHoldKeepsThatFileAndNoFileDetailsAreStored(): void
    {
        $t = $this->fixture();
        $this->upload($t);
        $extended = $this->upload($t);
        $t->documents->retain($t->f->application, $extended, (int) $t->repo->find($extended)['version'], false, '2035-01-31');
        $this->decide($t, '2026-09-01');
        $review = $this->review($t);
        $this->at($t, '2029-10-01');
        $review->scan(50);
        $row = $t->sql()->one(self::QUEUE, ['person_id' => $t->person->value]);
        self::assertSame([2, 1], [(int) $row['documents'], (int) $row['removable']]);
        self::assertStringNotContainsString('fictional-file', json_encode($row, JSON_THROW_ON_ERROR));

        // A hold on the application keeps every file on it, so nothing is left to remove and the listing goes.
        $holds = $t->f->documentHolds();
        $hold = $holds->review(
            $t->f->application,
            'case',
            'place',
            $holds->listing($t->f->application)['revision'],
            'Fictional case preservation.',
        );
        $holds->confirm(
            $t->f->application,
            new EntityId($hold['operation_id']),
            'case',
            'place',
            $hold['revision'],
            $hold['reason'],
            $hold['review_token'],
        );
        self::assertSame(1, $review->scan(50)['removed']);
        self::assertSame([], $t->sql()->rows(self::QUEUE));
    }

    public function testConfirmationRechecksHoldsApplicationsAndTheReviewedFiles(): void
    {
        $t = $this->fixture();
        $this->upload($t);
        $this->decide($t, '2026-09-01');
        $review = $this->review($t);
        $this->at($t, '2029-10-01');
        $review->scan(50);
        $queue = new EntityId($t->sql()->one(self::QUEUE, ['person_id' => $t->person->value])['id']);
        $reason = 'Fictional approved removal.';
        $reviewed = $review->review($queue, 1, 'dispose', $reason);
        $operation = new EntityId($reviewed['operation_id']);

        // A person hold placed after the review stops the removal.
        $this->hold($t, 'place');
        $this->rejects(
            fn () => $review->confirm($queue, 1, 'dispose', $reason, $operation, $reviewed['review_token']),
            ConcurrentModificationException::class,
        );
        $this->hold($t, 'release');

        // So does a new application awaiting a decision, even though the reviewed file is unchanged.
        $s = $t->f->campus->sis;
        $open = $s->legacyApplication($t->person, $s->program, $s->term)->id;
        $this->rejects(
            fn () => $review->confirm($queue, 1, 'dispose', $reason, $operation, $reviewed['review_token']),
            ConcurrentModificationException::class,
        );
        $s->sql->execute('DELETE FROM ' . $s->sql->quote('sis_applications') . ' WHERE '
            . $s->sql->quote('id') . ' = ?', [$open->value]);

        // So does a newer upload: the period restarts from it.
        $late = $this->upload($t);
        $this->rejects(
            fn () => $review->confirm($queue, 1, 'dispose', $reason, $operation, $reviewed['review_token']),
            ConcurrentModificationException::class,
        );
        self::assertSame('ready', $t->repo->find($late)['status']);
        self::assertSame([], $t->sql()->rows(self::DECISIONS));

        // A different reason, a stale version or an unknown action never reuses the reviewed proof.
        $this->rejects(
            fn () => $review->review($queue, 9, 'dispose', $reason),
            ConcurrentModificationException::class,
        );
        $this->rejects(fn () => $review->review($queue, 1, 'erase', $reason), ValidationException::class);
        $this->rejects(fn () => $review->review($queue, 1, 'dispose', ' '), ValidationException::class);
    }

    public function testWhoeverReleasedAHoldCannotApproveRemovalButCanKeepAndAnotherReviewerCanRemove(): void
    {
        $t = $this->fixture();
        $this->upload($t);
        $this->decide($t, '2026-09-01');
        $review = $this->review($t);
        $access = $t->f->campus->sis->access;
        $releaser = $access->actor;
        $this->at($t, '2029-10-01');
        $reason = 'Fictional approved removal.';

        // A removal reviewed before the hold is refused at confirmation once the same person released a hold.
        $review->scan(50);
        $queue = new EntityId($t->sql()->one(self::QUEUE, ['person_id' => $t->person->value])['id']);
        self::assertTrue($review->page()['queue'][0]['can_dispose']);
        $early = $review->review($queue, 1, 'dispose', $reason);
        $this->hold($t, 'place', 'case');
        $this->hold($t, 'release', 'case');
        $this->rejects(
            fn () => $review->confirm(
                $queue,
                1,
                'dispose',
                $reason,
                new EntityId($early['operation_id']),
                $early['review_token'],
            ),
            AccessDeniedException::class,
        );
        self::assertSame([], $t->sql()->rows(self::DECISIONS));

        // The screen and the review step use the same check; keeping longer stays allowed for the releaser.
        self::assertFalse($review->page()['queue'][0]['can_dispose']);
        $this->rejects(fn () => $review->review($queue, 1, 'dispose', $reason), AccessDeniedException::class);
        $kept = $review->review($queue, 1, 'keep', 'Fictional keep.', 1);
        self::assertFalse($kept['item']['can_dispose']);

        // A person hold released by the same reviewer counts too.
        $this->hold($t, 'place');
        $this->hold($t, 'release');
        self::assertFalse($review->page()['queue'][0]['can_dispose']);

        // Another reviewer sees Remove documents and the removal succeeds.
        $access->actor = $t->f->campus->sis->user();
        self::assertNotSame($releaser->value, $access->actor->value);
        self::assertTrue($review->page()['queue'][0]['can_dispose']);
        $reviewed = $review->review($queue, 1, 'dispose', $reason);
        self::assertTrue($reviewed['item']['can_dispose']);
        $operation = new EntityId($reviewed['operation_id']);
        $review->confirm($queue, 1, 'dispose', $reason, $operation, $reviewed['review_token']);
        self::assertSame('dispose', $t->sql()->rows(self::DECISIONS)[0]['action']);
    }

    public function testKeepingLongerLeavesTheListUntilTheExtraTimeHasPassed(): void
    {
        $t = $this->fixture();
        $document = $this->upload($t);
        $this->decide($t, '2026-09-01');
        $review = $this->review($t);
        $this->at($t, '2029-10-01');
        $review->scan(50);
        $queue = new EntityId($t->sql()->one(self::QUEUE, ['person_id' => $t->person->value])['id']);
        $reason = 'Fictional pending accreditation visit.';
        $reviewed = $review->review($queue, 1, 'keep', $reason, 2);
        $review->confirm($queue, 1, 'keep', $reason, new EntityId($reviewed['operation_id']), $reviewed['review_token'], 2);
        $row = $t->sql()->one(self::QUEUE, ['id' => $queue->value]);
        self::assertSame(['kept', '2031-10-01'], [$row['state'], $row['keep_until']]);
        self::assertSame('ready', $t->repo->find($document)['status']);
        $this->at($t, '2031-09-30');
        $review->scan(50);
        self::assertSame('kept', $t->sql()->one(self::QUEUE, ['id' => $queue->value])['state']);
        $this->at($t, '2031-10-01');
        self::assertSame(1, $review->scan(50)['queued']);
        self::assertSame('pending', $t->sql()->one(self::QUEUE, ['id' => $queue->value])['state']);
        $this->rejects(fn () => $review->review($queue, 3, 'keep', $reason, 11), ValidationException::class);
    }

    public function testAnUnverifiableDecisionDateKeepsTheDocuments(): void
    {
        $t = $this->fixture();
        $this->upload($t);
        // A decided application whose decision history was never recorded: nothing can be measured from it.
        $t->sql()->update('sis_applications', ['status' => 'rejected'], ['id' => $t->f->application->value]);
        $this->at($t, '2040-01-01');
        $this->review($t)->scan(50);
        self::assertSame([], $t->sql()->rows(self::QUEUE));
        self::assertSame('unverified', $this->review($t)->evaluate($t->person, '2040-01-01', [
            'applicant_years' => 3, 'student_years' => 5])['why']);
    }

    public function testPeriodsAreBoundedVersionCheckedAuditedAndNeedBothAdmissionsDuties(): void
    {
        $t = $this->fixture();
        $review = $this->review($t);
        $page = $review->page();
        self::assertSame([3, 5, 1], [$page['policy']['applicant_years'], $page['policy']['student_years'],
            $page['policy']['version']]);
        $review->savePolicy(4, 6, 1);
        $this->rejects(fn () => $review->savePolicy(4, 6, 1), ConcurrentModificationException::class);
        $this->rejects(fn () => $review->savePolicy(0, 6, 2), ValidationException::class);
        $this->rejects(fn () => $review->savePolicy(4, 51, 2), ValidationException::class);
        self::assertSame([4, 6], [$review->page()['policy']['applicant_years'],
            $review->page()['policy']['student_years']]);
        $actions = array_column($t->sql()->rows('sis_audit'), 'action');
        self::assertContains('admissions.document_retention_read', $actions);
        self::assertContains('admissions.document_retention_policy_changed', $actions);

        $access = $t->f->campus->sis->access;
        $access->staff = false;
        foreach (
            [['admin:dashboard', 'sis:admissions:manage'], ['admin:dashboard', 'sis:admissions:documents:retain'],
            ['sis:admissions:manage', 'sis:admissions:documents:retain']] as $grants
        ) {
            $access->grants = $grants;
            $this->rejects(fn () => $review->page(), AccessDeniedException::class);
            $this->rejects(fn () => $review->savePolicy(5, 7, 2), AccessDeniedException::class);
        }
        $access->grants = ['admin:dashboard', 'sis:admissions:manage', 'sis:admissions:documents:retain'];
        self::assertSame([], $review->page()['queue']);
    }

    public function testTheScanResumesInBatchesAndMigrationIsRepeatableAndRefusesRollback(): void
    {
        $t = $this->fixture();
        $this->upload($t);
        $s = $t->f->campus->sis;
        $other = $s->legacyPerson($s->user(), 'Fictional', 'Second applicant');
        $application = $s->legacyApplication($other->id, $s->program, $s->term)->id;
        $t->documents->upload($application, EntityId::generate(), 'fictional-file.pdf', self::PDF, true);
        $t->worker->run(3);
        $review = $this->review($t);
        self::assertFalse($review->scan(1)['wrapped']);
        self::assertNotNull($t->sql()->one('sis_document_retention_policy', [])['scan_after']);
        self::assertSame(1, $review->scan(1)['examined']);
        // A short batch finishes the pass and starts over from the first person next time.
        self::assertSame(['examined' => 0, 'queued' => 0, 'removed' => 0, 'wrapped' => true], $review->scan(1));
        self::assertNull($t->sql()->one('sis_document_retention_policy', [])['scan_after']);

        $migration = new \CreateSisDocumentRetentionReview('20261229000004');
        $migration->setObjectMap(new \ArrayObject([
            'phpmig.adapter' => new DbalMigrationAdapter($s->connection, 'migration'),
        ]));
        $migration->up();
        $migration->up();
        self::assertCount(1, $t->sql()->rows('sis_document_retention_policy'));
        $this->expectException(\LogicException::class);
        $migration->down();
    }

    private function fixture(): object
    {
        $f = new AdmissionCaseworkFixture();
        $s = $f->campus->sis;
        $root = '/tmp/etsis-retention-tests-' . bin2hex(random_bytes(8));
        $this->roots[] = $root;
        $storage = new PrivateAdmissionDocumentStorage($f->campus->cipher, $root);
        // A one-year file deadline, well inside the person-level periods.
        $policy = new AdmissionDocumentPolicy(true, 365, true);
        $repo = new SqlAdmissionDocumentRepository($s->sql);
        $scanner = new class implements AdmissionDocumentScanner {
            public function scan(#[\SensitiveParameter] string $bytes): string
            {
                return 'clean';
            }
        };
        return new class (
            $f,
            $storage,
            $root,
            $repo,
            $f->documents($storage, $policy),
            new AdmissionDocumentWorker(
                $repo,
                $s->admissions,
                $storage,
                $scanner,
                $policy,
                $f->campus->cipher,
                $s->transactions,
                $s->clock,
                $f->documentHolds(),
            ),
            new AdmissionDocumentContent($f->campus->cipher, $storage),
            $s->admissions->application($f->application)->personId,
        ) {
            public function __construct(
                public AdmissionCaseworkFixture $f,
                public PrivateAdmissionDocumentStorage $storage,
                public string $root,
                public SqlAdmissionDocumentRepository $repo,
                public AdmissionDocumentService $documents,
                public AdmissionDocumentWorker $worker,
                public AdmissionDocumentContent $content,
                public EntityId $person,
            ) {
            }

            public function sql(): \Infrastructure\Persistence\SqlRecords
            {
                return $this->f->campus->sis->sql;
            }
        };
    }

    private function review(object $t): DocumentRetentionReview
    {
        $f = $t->f;
        $s = $f->campus->sis;
        return new DocumentRetentionReview(
            new SqlDocumentRetentionReviewRepository($s->sql),
            $t->repo,
            $s->admissions,
            $t->content,
            $s->decisionLedger(),
            $f->documentHolds(),
            $s->access,
            $s->transactions,
            $s->audit,
            $s->clock,
            new ReviewProof($f->campus->cipher, $s->clock),
            $f->campus->cipher,
        );
    }

    private function upload(object $t): EntityId
    {
        $id = EntityId::generate();
        $t->documents->upload($t->f->application, $id, 'fictional-file.pdf', self::PDF, false);
        $t->worker->run(3);
        self::assertSame('ready', $t->repo->find($id)['status']);
        return $id;
    }

    /** @param list<EntityId> $evidence */
    private function decide(object $t, string $day, bool $accept = false, array $evidence = []): void
    {
        $s = $t->f->campus->sis;
        $this->at($t, $day);
        $decisions = $s->decisionService(evidence: new AdmissionEvidenceService(
            $t->repo,
            $t->content,
            $s->clock,
        ));
        $review = $decisions->review($t->f->application, $accept, 'Fictional decision.', array_map(
            fn (EntityId $id): array => ['id' => $id->value, 'version' => (int) $t->repo->find($id)['version']],
            $evidence,
        ));
        $decisions->commit($t->f->application, $review['review_token']);
    }

    private function hold(object $t, string $action, string $scope = 'person'): void
    {
        $holds = $t->f->documentHolds();
        $application = $t->f->application;
        $review = $holds->review(
            $application,
            $scope,
            $action,
            $holds->listing($application)['revision'],
            'Fictional preservation review.',
        );
        $holds->confirm(
            $application,
            new EntityId($review['operation_id']),
            $scope,
            $action,
            $review['revision'],
            $review['reason'],
            $review['review_token'],
        );
    }

    private function student(object $t): EntityId
    {
        $s = $t->f->campus->sis;
        $template = $s->sql->rows('sis_students', [], 1)[0] ?? null;
        $id = EntityId::generate();
        $row = ['id' => $id->value, 'person_id' => $t->person->value, 'entry_term_id' => $s->term->value,
            'active' => 1, 'primary_program_id' => $s->program->value];
        $s->sql->insert('sis_students', $template === null ? $row : [...$template, ...$row]);
        return $id;
    }

    private function enroll(object $t, EntityId $student, string $termEnds, string $status): void
    {
        $s = $t->f->campus->sis;
        $term = EntityId::generate()->value;
        $template = $s->sql->one('sis_terms', ['id' => $s->term->value]);
        $s->sql->insert('sis_terms', [...$template, 'id' => $term, 'code' => 'RT' . substr($term, -8),
            'starts_on' => substr($termEnds, 0, 4) . '-01-05', 'ends_on' => $termEnds,
            'add_drop_ends_on' => substr($termEnds, 0, 4) . '-01-12']);
        $section = $s->section();
        $row = [
            'id' => EntityId::generate()->value, 'student_id' => $student->value, 'section_id' => $section->id->value,
            'term_id' => $term, 'status' => $status, 'registered_at' => '2026-01-05T10:00:00Z',
            'status_at' => '2026-01-05T10:00:00Z', 'version' => 1,
        ];
        $template = $s->sql->rows('sis_enrollments', [], 1)[0] ?? null;
        $s->sql->insert('sis_enrollments', $template === null ? $row : [...$template, ...$row]);
    }

    private function at(object $t, string $day): void
    {
        $t->f->campus->sis->clock->time = new DateTimeImmutable($day . 'T09:00:00-08:00');
    }

    private function rejects(callable $run, string $type): void
    {
        try {
            $run();
        } catch (\Throwable $error) {
            self::assertInstanceOf($type, $error, $error::class . ': ' . $error->getMessage());
            return;
        }
        self::fail('Expected ' . $type);
    }
}
