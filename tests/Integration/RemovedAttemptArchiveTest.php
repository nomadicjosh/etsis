<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\AcademicRecord\Event\ArchivedRegisteredCreditsWereCorrected;
use Domain\AcademicRecord\RemovedAttemptArchive;
use Domain\AcademicRecord\Service\RemovedAttemptCorrectionService;
use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\ValueObject\AccountId;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Service\ReviewProof;
use Infrastructure\Persistence\Repository\SqlAcademicCreditRepository;
use Domain\AcademicRecord\ValueObject\RemovedAttemptArchiveId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Operations\MaintenanceState;
use Domain\Shared\ValueObject\EntityId;
use EventStoreFixture;
use Infrastructure\Persistence\Repository\SqlSectionVersionRepository;
use Infrastructure\Projection\SqlRegistrationRoutingRecovery;
use PHPUnit\Framework\TestCase;
use SisFixture;

final class RemovedAttemptArchiveTest extends TestCase
{
    private ?\Tests\Support\WorkflowRecoveryFixture $native = null;

    protected function tearDown(): void
    {
        $this->native?->close();
    }

    private function fixture(): SisFixture
    {
        if (getenv('ETSIS_WORKFLOW_NATIVE_QUALIFICATION') !== '1') {
            return new SisFixture();
        }
        require_once dirname(__DIR__) . '/Support/WorkflowRecoveryFixture.php';
        $this->native = new \Tests\Support\WorkflowRecoveryFixture();
        return $this->native->sis;
    }

    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
    }

    public function testReviewedCorrectionAndRetryDoNotChangeALaterRegistration(): void
    {
        $sis = $this->fixture();
        $student = $sis->student()->id;
        $section = $sis->section()->id;
        $enrollment = $sis->service->register($student, $section)->id;
        $drop = $sis->drops->review($student, $section);
        $dropOperation = new EntityId($drop['operation_id']);
        $dropReceipt = $sis->drops->commit(
            $student,
            $section,
            $enrollment,
            $drop['version'],
            $dropOperation,
            $drop['revision'],
            $drop['effective_on'],
        );
        $replacement = $sis->service->register($student, $section);
        $account = new AccountId($sis->sql->one('sis_student_accounts', [
            'student_id' => $student->value,
            'term_id' => $sis->term->value,
        ])['id']);
        $history = EventStoreFixture::history($sis->connection->queryBuilder());
        $financialStream = new StreamReference($account, 'student_account');
        $financialHead = $history->latest($financialStream);
        self::assertNotNull($financialHead);
        self::assertSame('reversed', $dropReceipt['course_charge']);
        $corrections = $this->corrections($sis);
        $tables = ['sis_academic_credits', 'sis_enrollments', 'sis_student_accounts'];
        $before = array_map($sis->sql->rows(...), $tables);
        $routes = $sis->sql->rows('sis_registration_streams');
        $view = $corrections->view($student, $section, $enrollment);
        $reason = 'Fictional archived registration evidence.';
        $review = $corrections->review($student, $section, $enrollment, $view['expected_version'], 4500, $reason);
        $operation = new EntityId($review['operation_id']);
        $confirm = static fn (): array => $corrections->confirm(
            $student,
            $section,
            $enrollment,
            $operation,
            $review['expected_version'],
            $review['registered_milli'],
            $reason,
            $review['review_token'],
        );
        $saved = $confirm();
        self::assertSame($student->value, $saved['student_id']);
        self::assertSame($section->value, $saved['section_id']);
        self::assertSame($enrollment->value, $saved['enrollment_id']);
        self::assertSame(4500, $saved['registered_milli']);
        self::assertSame($saved, $confirm());
        self::assertSame($saved, $corrections->receipt($student, $section, $enrollment, $operation));
        $receiptReads = $sis->sql->rows('sis_audit', ['action' => 'registration.archived_credits_receipt_read']);
        self::assertSame([$enrollment->value], array_column($receiptReads, 'subject_id'));
        $next = $corrections->review($student, $section, $enrollment, 1, 4200, $reason);
        $nextReceipt = $corrections->confirm(
            $student,
            $section,
            $enrollment,
            new EntityId($next['operation_id']),
            $next['expected_version'],
            $next['registered_milli'],
            $reason,
            $next['review_token'],
        );
        self::assertSame(4500, $nextReceipt['previous_registered_milli']);
        self::assertSame($saved, $confirm());
        self::assertSame($before, array_map($sis->sql->rows(...), $tables));
        self::assertSame($routes, $sis->sql->rows('sis_registration_streams'));
        self::assertSame($financialHead->hash, $history->latest($financialStream)?->hash);
        self::assertSame($dropReceipt, $sis->drops->receipt($dropOperation, $student));
        $balance = $sis->accounts->get($account);
        self::assertSame(10000, $balance->balance()->minor);
        self::assertTrue($balance->entry($enrollment)['reversed']);
        self::assertFalse($balance->entry($replacement->id)['reversed']);
        self::assertSame(4200, $corrections->view($student, $section, $enrollment)['archived_registered_milli']);
        $chronology = $corrections->history($student, $section, $enrollment);
        self::assertNull($chronology['next_cursor']);
        self::assertSame([3000, 4500], array_column($chronology['items'], 'previous_registered_milli'));
        self::assertSame([4500, 4200], array_column($chronology['items'], 'registered_milli'));
        self::assertArrayNotHasKey('reason', $chronology['items'][0]);

        $creditRoute = $sis->sql->one('sis_academic_credit_streams', ['enrollment_id' => $enrollment->value]);
        $credit = new EntityId($creditRoute['id']);
        $mode = $this->createStub(MaintenanceMode::class);
        $mode->method('status')->willReturn(MaintenanceState::down(300, $sis->clock->now()));
        $repair = new SqlRegistrationRoutingRecovery(
            $sis->sql,
            $history,
            $sis->registration,
            new SqlSectionVersionRepository($sis->sql),
            $sis->enrollmentLedger(),
            $sis->academicCredits(),
            $mode,
            $sis->transactions,
        );
        $removedRoute = $sis->sql->one('sis_registration_streams', ['id' => $enrollment->value]);
        $replacementRoute = $sis->sql->one('sis_registration_streams', ['id' => $replacement->id->value]);
        $sis->sql->execute('DELETE FROM sis_academic_credit_streams WHERE id = ?', [$credit->value]);
        $sis->sql->update('sis_registration_streams', ['last_sequence' => 99], ['id' => $enrollment->value]);
        try {
            $corrections->receipt($student, $section, $enrollment, $operation);
            self::fail('The correction receipt was returned without verified academic routing.');
        } catch (RecordNotFoundException) {
            self::assertSame('needs_reconciliation', $repair->run($enrollment, $credit, false, 500));
        }
        self::assertSame('applied', $repair->run($enrollment, $credit, true, 500));
        self::assertSame('ready', $repair->run($enrollment, $credit, false, 500));
        self::assertSame($saved, $corrections->receipt($student, $section, $enrollment, $operation));
        self::assertSame($chronology, $corrections->history($student, $section, $enrollment));
        self::assertSame($dropReceipt, $sis->drops->receipt($dropOperation, $student));
        self::assertSame($creditRoute, $sis->sql->one('sis_academic_credit_streams', ['id' => $credit->value]));
        self::assertSame($removedRoute, $sis->sql->one('sis_registration_streams', [
            'id' => $enrollment->value,
        ]));
        self::assertSame($replacementRoute, $sis->sql->one('sis_registration_streams', [
            'id' => $replacement->id->value,
        ]));
        self::assertSame($before, array_map($sis->sql->rows(...), $tables));
        self::assertSame($financialHead->hash, $history->latest($financialStream)?->hash);

        $budget = new HistoryReadBudget();
        $closure = $sis->enrollmentLedger()->earlyRemoval($enrollment, $student, $section, $sis->term, $budget);
        [, $academic] = $sis->academicCredits()->decisionRecord($student, $section, $enrollment, true, $budget);
        foreach ([$closure->operation->value, $academic->decision()] as $sourceOperation) {
            $sourceReceipt = $sis->sql->one('sis_history_operations', ['id' => $sourceOperation]);
            $sis->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$sourceOperation]);
            $auditBefore = $sis->sql->rows('sis_audit', ['action' => 'registration.archived_credits_receipt_read']);
            try {
                $corrections->receipt($student, $section, $enrollment, $operation);
                self::fail('The archive receipt was returned without a source operation receipt.');
            } catch (CorruptHistoryException) {
                self::assertSame($auditBefore, $sis->sql->rows('sis_audit', [
                    'action' => 'registration.archived_credits_receipt_read',
                ]));
            } finally {
                $sis->sql->insert('sis_history_operations', $sourceReceipt);
            }
        }
        self::assertSame($saved, $corrections->receipt($student, $section, $enrollment, $operation));
    }

    public function testFailedAuditLeavesNoArchiveAndACompetingReviewBecomesStale(): void
    {
        $sis = $this->fixture();
        $student = $sis->student()->id;
        $section = $sis->section()->id;
        $enrollment = $sis->service->register($student, $section)->id;
        $sis->service->drop($student, $section);
        $corrections = $this->corrections($sis);
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willThrowException(new \RuntimeException('Fictional audit failure.'));
        $broken = $this->corrections($sis, $audit);
        $reason = 'Fictional archived registration evidence.';
        $review = $corrections->review($student, $section, $enrollment, 0, 4500, $reason);
        $competing = $corrections->review($student, $section, $enrollment, 0, 5500, $reason);
        $confirm = static fn (RemovedAttemptCorrectionService $service, array $review): array => $service->confirm(
            $student,
            $section,
            $enrollment,
            new EntityId($review['operation_id']),
            $review['expected_version'],
            $review['registered_milli'],
            $reason,
            $review['review_token'],
        );
        $tables = ['sis_history_events', 'sis_history_streams', 'sis_history_operations', 'sis_audit'];
        $before = array_map($sis->sql->rows(...), $tables);
        try {
            $confirm($broken, $review);
            self::fail('The archive correction survived its failed audit.');
        } catch (\RuntimeException $exception) {
            self::assertSame('Fictional audit failure.', $exception->getMessage());
        }
        self::assertSame($before, array_map($sis->sql->rows(...), $tables));
        $closure = $sis->enrollmentLedger()->earlyRemoval(
            $enrollment,
            $student,
            $section,
            $sis->term,
            new HistoryReadBudget(),
        );
        $changedSource = $this->createStub(AuditTrail::class);
        $changedSource->method('record')->willReturnCallback(
            static function (EntityId $actor, string $action, EntityId $subject) use ($sis, $closure): void {
                $sis->audit->record($actor, $action, $subject);
                $sis->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$closure->operation->value]);
            },
        );
        try {
            $confirm($this->corrections($sis, $changedSource), $review);
            self::fail('The correction survived the loss of its source receipt during the final audit.');
        } catch (CorruptHistoryException) {
            self::assertSame($before, array_map($sis->sql->rows(...), $tables));
        }
        self::assertSame(4500, $confirm($corrections, $review)['registered_milli']);
        $operation = new EntityId($review['operation_id']);
        $beforeFailedReads = array_map($sis->sql->rows(...), $tables);
        $reads = [
            fn () => $broken->receipt($student, $section, $enrollment, $operation),
            fn () => $broken->history($student, $section, $enrollment),
        ];
        foreach ($reads as $read) {
            try {
                $read();
                self::fail('Private archive details were returned after a failed read audit.');
            } catch (\RuntimeException $exception) {
                self::assertSame('Fictional audit failure.', $exception->getMessage());
            }
        }
        self::assertSame($beforeFailedReads, array_map($sis->sql->rows(...), $tables));
        $actor = $sis->access->actor;
        $differentActor = $sis->user();
        $actorChange = $this->createStub(AuditTrail::class);
        $actorChange->method('record')->willReturnCallback(
            static function (EntityId $actor, string $action, EntityId $subject) use ($sis, $differentActor): void {
                $sis->audit->record($actor, $action, $subject);
                $sis->access->actor = $differentActor;
            },
        );
        $unavailable = $this->corrections($sis, $actorChange);
        $readsAfterActorChange = [
            fn () => $unavailable->receipt($student, $section, $enrollment, $operation),
            fn () => $unavailable->history($student, $section, $enrollment),
        ];
        $expected = array_map($sis->sql->rows(...), $tables);
        foreach ($readsAfterActorChange as $read) {
            try {
                $read();
                self::fail('The archive returned private details after the staff account changed.');
            } catch (AccessDeniedException) {
                self::assertSame($expected, array_map($sis->sql->rows(...), $tables));
            } finally {
                $sis->access->actor = $actor;
            }
        }
        $this->expectException(ConcurrentModificationException::class);
        $confirm($corrections, $competing);
    }

    public function testHistoryCursorKeepsItsOriginalHeadAfterAnotherCorrection(): void
    {
        $sis = $this->fixture();
        $student = $sis->student()->id;
        $section = $sis->section()->id;
        $enrollment = $sis->service->register($student, $section)->id;
        $sis->service->drop($student, $section);
        $corrections = $this->corrections($sis);
        $reason = 'Fictional historical quantity evidence.';
        $record = static function (int $version) use ($corrections, $student, $section, $enrollment, $reason): string {
            $milli = 3100 + $version;
            $review = $corrections->review($student, $section, $enrollment, $version, $milli, $reason);
            $corrections->confirm(
                $student,
                $section,
                $enrollment,
                new EntityId($review['operation_id']),
                $version,
                $milli,
                $reason,
                $review['review_token'],
            );
            return $review['operation_id'];
        };
        for ($version = 0; $version < 21; ++$version) {
            $record($version);
        }
        $first = $corrections->history($student, $section, $enrollment);
        self::assertSame(range(1, 20), array_column($first['items'], 'version'));
        self::assertNotNull($first['next_cursor']);
        $lastOperation = $record(21);

        $continued = $corrections->history($student, $section, $enrollment, $first['next_cursor']);
        self::assertSame([21], array_column($continued['items'], 'version'));
        self::assertNull($continued['next_cursor']);
        $fresh = $corrections->history($student, $section, $enrollment);
        $tail = $corrections->history($student, $section, $enrollment, $fresh['next_cursor']);
        self::assertSame([21, 22], array_column($tail['items'], 'version'));
        $sis->sql->update('sis_history_operations', ['sealed_receipt' => 'corrupt'], ['id' => $lastOperation]);
        $this->expectException(CorruptHistoryException::class);
        $corrections->history($student, $section, $enrollment, $fresh['next_cursor']);
    }

    public function testProtectedArchiveReplayPreservesRemovedAcademicAndRegistrationFacts(): void
    {
        $sis = $this->fixture();
        $student = $sis->student()->id;
        $section = $sis->section()->id;
        $enrollment = $sis->service->register($student, $section)->id;
        $sis->service->drop($student, $section);

        $budget = new \Domain\Shared\EventSourcing\HistoryReadBudget();
        $credits = $sis->academicCredits();
        [$credit, $root] = $credits->decisionRecord($student, $section, $enrollment, true, $budget);
        $closure = $sis->enrollmentLedger()->earlyRemoval($enrollment, $student, $section, $sis->term, $budget);
        $effectiveAt = $credits->verifyEarlyRemoval($credit, $root, $closure, $budget);
        $original = $root->registeredCredits()['attempted_milli'];

        $id = new RemovedAttemptArchiveId($enrollment->value);
        $stream = new StreamReference($id, RemovedAttemptArchive::STREAM);
        $operation = EntityId::generate();
        $payload = [
            'decision_id' => $operation->value,
            'previous_decision_id' => null,
            'source' => [
                'enrollment_id' => $enrollment->value,
                'student_id' => $student->value,
                'section_id' => $section->value,
                'credit_id' => $credit->value,
                'enrollment_closure_event_id' => $closure->id->value,
                'academic_drop_decision_id' => $root->decision(),
                'registered_milli_at_removal' => $original,
            ],
            'previous_registered_milli' => $original,
            'registered_milli' => 4500,
        ];
        $event = ArchivedRegisteredCreditsWereCorrected::occur(
            $id,
            $payload,
            ['__aggregate_type' => RemovedAttemptArchive::STREAM],
        )->withPlayhead(1);
        $history = EventStoreFixture::history($sis->connection->queryBuilder());
        $framework = EventStoreFixture::framework($sis->connection->queryBuilder());
        try {
            $framework->commit($event);
            self::fail('An archive correction was accepted without attributed command context.');
        } catch (CorruptHistoryException) {
            self::assertNull($history->latest($stream));
        }
        $history->append(
            $stream,
            $operation,
            0,
            new EventContext(
                $sis->access->actor,
                $effectiveAt,
                $operation,
                new EntityId($root->decision()),
                'Fictional roster correction.',
            ),
            [$event],
        );

        $archive = RemovedAttemptArchive::root($id);
        $saved = $history->latest($stream);
        self::assertInstanceOf(ArchivedRegisteredCreditsWereCorrected::class, $saved->event);
        $archive->acceptHistorical($saved->event);
        self::assertSame(4500, $archive->registeredMilli());
        $frameworkArchive = RemovedAttemptArchive::reconstituteFromEventStream(
            $framework->getAggregateHistoryFor($id),
        );
        self::assertSame(4500, $frameworkArchive->registeredMilli());
        self::assertEquals($payload['source'], $archive->source());
        self::assertSame(1, $history->verifyOperation($operation));
        self::assertSame([], $sis->sql->rows('sis_academic_credits'));
        [, $unchanged] = $credits->decisionRecord($student, $section, $enrollment, true, $budget);
        self::assertSame($original, $unchanged->registeredCredits()['attempted_milli']);
        self::assertSame($root->decision(), $unchanged->decision());

        $this->expectException(CorruptHistoryException::class);
        $archive->acceptHistorical(ArchivedRegisteredCreditsWereCorrected::occur(
            $id,
            array_replace($payload, [
                'decision_id' => EntityId::generate()->value,
                'previous_decision_id' => $operation->value,
                'registered_milli' => 5000,
            ]),
            ['__aggregate_type' => RemovedAttemptArchive::STREAM],
        )->withPlayhead(2));
    }

    private function corrections(SisFixture $sis, ?AuditTrail $audit = null): RemovedAttemptCorrectionService
    {
        return new RemovedAttemptCorrectionService(
            $sis->academicCredits(),
            $sis->enrollmentLedger(),
            new SqlAcademicCreditRepository($sis->sql),
            EventStoreFixture::history($sis->connection->queryBuilder()),
            $sis->access,
            $sis->transactions,
            $audit ?? $sis->audit,
            new ReviewProof($sis->dropCipher, $sis->clock),
        );
    }
}
