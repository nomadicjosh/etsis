<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\AcademicRecord\ArchivedCeuAward;
use Domain\AcademicRecord\Event\ArchivedCeuAwardWasCorrected;
use Domain\AcademicRecord\Service\ArchivedCeuCorrectionService;
use Domain\AcademicRecord\ValueObject\ArchivedCeuAwardId;
use Domain\Audit\Repository\AuditTrail;
use Domain\Registration\RegistrationWindow;
use Domain\Registration\ValueObject\OfferingCeuChoice;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Operations\MaintenanceMode;
use Domain\Shared\Operations\MaintenanceState;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\DateRange;
use Domain\Shared\ValueObject\EntityId;
use EventStoreFixture;
use Infrastructure\Persistence\Repository\SqlSectionVersionRepository;
use Infrastructure\Projection\SqlRegistrationRoutingRecovery;
use PHPUnit\Framework\TestCase;
use Tests\Support\EarnedCeuFixture;

final class ArchivedCeuAwardTest extends TestCase
{
    private ?\Tests\Support\WorkflowRecoveryFixture $native = null;

    protected function tearDown(): void
    {
        $this->native?->close();
    }

    private function fixture(): EarnedCeuFixture
    {
        require_once dirname(__DIR__) . '/Support/EarnedCeuFixture.php';
        if (getenv('ETSIS_WORKFLOW_NATIVE_QUALIFICATION') === '1') {
            require_once dirname(__DIR__) . '/Support/WorkflowRecoveryFixture.php';
            $this->native = new \Tests\Support\WorkflowRecoveryFixture();
        }
        return new EarnedCeuFixture(complete: false, sis: $this->native?->sis);
    }

    public function testCorrectedHistoryPreservesVerifiedRevocationAndRemoval(): void
    {
        $f = $this->fixture();
        $sis = $f->sis;
        $original = new EntityId($f->confirm($f->review(0))['operation_id']);
        $revocation = $f->confirm($f->review(null));
        $section = $f->offering->section->id;
        $sis->service->drop($f->student, $section);
        $f->offering->editor->continuingEducation(
            'sections',
            $section,
            new OfferingCeuChoice('fixed', 9000),
            $f->offering->editor->continuingEducationSettings('sections', $section)['revision'],
        );
        $f->offering->amend($f->offering->publish());
        $basis = $sis->transactions->run(fn (): array => $f->service->removedAwardEvidence(
            $f->student,
            $section,
            $f->enrollment,
            $original,
            new HistoryReadBudget(),
        ));
        self::assertSame($revocation['operation_id'], $basis['source']['revocation_decision_id']);
        self::assertSame(0, $basis['source']['award']['earned_milli']);

        $id = new ArchivedCeuAwardId($original->value);
        $history = EventStoreFixture::history($sis->connection->queryBuilder());
        $service = new ArchivedCeuCorrectionService(
            $f->service,
            $history,
            $sis->transactions,
            $sis->audit,
            new ReviewProof($sis->dropCipher, $sis->clock),
        );
        $record = [$f->student, $section, $f->enrollment, $original];
        $before = $service->view(...$record);
        self::assertSame(0, $before['expected_version']);
        $reason = 'Fictional correction.';
        $completed = $basis['source']['award']['completed_on'];
        self::assertSame(1250, $before['original']['offered_milli']);
        try {
            $service->review(...[...$record, 0, 9000, $completed, $reason]);
            self::fail('The archived review used the replacement offering ceiling.');
        } catch (ValidationException $exception) {
            self::assertSame('earned_milli', $exception->errors[0]['field']);
        }
        $review = $service->review(...[...$record, 0, 750, $completed, $reason]);
        $operation = new EntityId($review['operation_id']);
        $confirmation = [...$record, $operation, 0, 750, $completed, $reason, $review['review_token']];
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willThrowException(new \RuntimeException('Fictional audit failure.'));
        $broken = new ArchivedCeuCorrectionService(
            $f->service,
            $history,
            $sis->transactions,
            $audit,
            new ReviewProof($sis->dropCipher, $sis->clock),
        );
        $tables = ['sis_history_events', 'sis_history_streams', 'sis_history_operations', 'sis_audit'];
        $beforeFailure = array_map($sis->sql->rows(...), $tables);
        try {
            $broken->confirm(...$confirmation);
            self::fail('The archived CEU correction survived its failed audit.');
        } catch (\RuntimeException $exception) {
            self::assertSame('Fictional audit failure.', $exception->getMessage());
        }
        self::assertSame($beforeFailure, array_map($sis->sql->rows(...), $tables));
        $changedSource = $this->createStub(AuditTrail::class);
        $changedSource->method('record')->willReturnCallback(
            static function (EntityId $actor, string $action, EntityId $subject) use ($sis, $revocation): void {
                $sis->audit->record($actor, $action, $subject);
                $sis->sql->execute('DELETE FROM sis_history_operations WHERE id = ?', [$revocation['operation_id']]);
            },
        );
        $unverifiable = new ArchivedCeuCorrectionService(
            $f->service,
            $history,
            $sis->transactions,
            $changedSource,
            new ReviewProof($sis->dropCipher, $sis->clock),
        );
        try {
            $unverifiable->confirm(...$confirmation);
            self::fail('The correction survived the loss of the revocation receipt during the final audit.');
        } catch (CorruptHistoryException) {
            self::assertSame($beforeFailure, array_map($sis->sql->rows(...), $tables));
        }
        try {
            $service->confirmed(...$confirmation);
            self::fail('An unconfirmed archived CEU correction returned a result.');
        } catch (RecordNotFoundException) {
            self::assertSame($beforeFailure, array_map($sis->sql->rows(...), $tables));
        }
        $receipt = $service->confirm(...$confirmation);
        $afterConfirm = array_map($sis->sql->rows(...), $tables);
        self::assertSame($receipt, $service->confirmed(...$confirmation));
        self::assertSame($afterConfirm, array_map($sis->sql->rows(...), $tables));
        $registrar = $sis->access->actor;
        $sis->access->actor = $sis->user();
        try {
            $service->confirmed(...$confirmation);
            self::fail('Another staff member read the confirmed archived CEU correction.');
        } catch (AccessDeniedException | RecordNotFoundException) {
            self::assertSame($afterConfirm, array_map($sis->sql->rows(...), $tables));
        } finally {
            $sis->access->actor = $registrar;
        }
        self::assertSame($f->student->value, $receipt['student_id']);
        self::assertSame($section->value, $receipt['section_id']);
        self::assertSame($f->enrollment->value, $receipt['enrollment_id']);
        self::assertSame($original->value, $receipt['award_decision_id']);
        self::assertSame($receipt, $service->confirm(...$confirmation));
        self::assertSame($receipt, $service->receipt(...[...$record, $operation]));
        self::assertSame($receipt, $service->findReceipt($f->student, $operation));
        $other = [[$f->student, $original], [EntityId::generate(), $operation], [$f->student, EntityId::generate()]];
        foreach ($other as $query) {
            try {
                $service->findReceipt(...$query);
                self::fail('A mismatched reference disclosed archived evidence.');
            } catch (RecordNotFoundException) {
                self::assertCount(2, $sis->sql->rows('sis_audit', ['action' => 'academic.archived_ceu_receipt_read']));
            }
        }
        $chronology = $service->history(...$record);
        foreach (['receipt', 'history'] as $read) {
            $audit = $this->createMock(AuditTrail::class);
            $audit->expects(self::once())->method('record')->with(
                $sis->access->actor,
                'academic.archived_ceu_' . $read . '_read',
                $f->enrollment,
            )->willReturnCallback(static function () use ($sis, $operation): void {
                $sis->sql->update(
                    'sis_history_operations',
                    ['sealed_receipt' => 'fictional invalid archived CEU receipt'],
                    ['id' => $operation->value],
                );
            });
            $guarded = new ArchivedCeuCorrectionService(
                $f->service,
                $history,
                $sis->transactions,
                $audit,
                new ReviewProof($sis->dropCipher, $sis->clock),
            );
            try {
                if ($read === 'receipt') {
                    $guarded->receipt(...[...$record, $operation]);
                } else {
                    $guarded->history(...$record);
                }
                self::fail('The archived CEU evidence changed during the read audit.');
            } catch (CorruptHistoryException) {
                self::assertSame($receipt, $service->receipt(...[...$record, $operation]));
            }
        }
        $sis->access->actor = $sis->user();
        try {
            self::assertSame($chronology, $service->history(...$record));
            try {
                $service->findReceipt($f->student, $operation);
                self::fail('Another actor retrieved the archived receipt by reference.');
            } catch (RecordNotFoundException) {
                self::assertNotSame($registrar->value, $sis->access->actor->value);
            }
            try {
                $service->receipt(...[...$record, $operation]);
                self::fail('A different registrar retrieved the original confirmation receipt.');
            } catch (RecordNotFoundException) {
                self::assertNotSame($registrar->value, $sis->access->actor->value);
            }
        } finally {
            $sis->access->actor = $registrar;
        }
        $receiptReads = $sis->sql->rows('sis_audit', ['action' => 'academic.archived_ceu_receipt_read']);
        self::assertSame(array_fill(0, 4, $f->enrollment->value), array_column($receiptReads, 'subject_id'));
        $historyReads = $sis->sql->rows('sis_audit', ['action' => 'academic.archived_ceu_history_read']);
        self::assertSame(array_fill(0, 2, $f->enrollment->value), array_column($historyReads, 'subject_id'));
        $beforeFailedReads = array_map($sis->sql->rows(...), $tables);
        $reads = [
            fn () => $broken->findReceipt($f->student, $operation),
            fn () => $broken->receipt(...[...$record, $operation]),
            fn () => $broken->history(...$record),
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
        $revokedAccess = $this->createStub(AuditTrail::class);
        $revokedAccess->method('record')->willReturnCallback(
            static function (EntityId $actor, string $action, EntityId $subject) use ($sis): void {
                $sis->audit->record($actor, $action, $subject);
                $sis->access->staff = false;
            },
        );
        $unavailable = new ArchivedCeuCorrectionService(
            $f->service,
            $history,
            $sis->transactions,
            $revokedAccess,
            new ReviewProof($sis->dropCipher, $sis->clock),
        );
        $readsAfterRevocation = [
            fn () => $unavailable->findReceipt($f->student, $operation),
            fn () => $unavailable->receipt(...[...$record, $operation]),
            fn () => $unavailable->history(...$record),
        ];
        foreach ($readsAfterRevocation as $read) {
            try {
                $read();
                self::fail('The archive returned private details after staff authority was revoked.');
            } catch (AccessDeniedException) {
                self::assertSame($beforeFailedReads, array_map($sis->sql->rows(...), $tables));
            } finally {
                $sis->access->staff = true;
            }
        }
        self::assertSame($original->value, $chronology['award_decision_id']);
        self::assertNull($chronology['next_cursor']);
        self::assertSame([[
            'version' => 1,
            'before' => $receipt['before'],
            'after' => $receipt['after'],
            'effective_at' => $receipt['effective_at'],
            'recorded_at' => $receipt['recorded_at'],
        ]], $chronology['items']);
        $payload = [
            'decision_id' => $operation->value,
            'previous_decision_id' => null,
            'source' => $basis['source'],
            'before' => $receipt['before'],
            'after' => $receipt['after'],
        ];
        $framework = EventStoreFixture::framework($sis->connection->queryBuilder());
        $archive = ArchivedCeuAward::reconstituteFromEventStream($framework->getAggregateHistoryFor($id));
        self::assertSame(750, $archive->award()['earned_milli']);
        self::assertSame(0, $archive->source()['award']['earned_milli']);
        self::assertSame(1, $history->verifyOperation($operation));
        self::assertNull($f->service->view($f->student, $section, $f->enrollment, true)['earned_ceus']['earned_milli']);
        self::assertSame([], $f->records()->record($f->student));

        $replacement = $sis->service->register($f->student, $section);
        self::assertSame(9000, $f->service->view($f->student, $section, $replacement->id)['offered_milli']);
        $currentRecord = $f->records()->record($f->student);
        $credit = new EntityId($basis['source']['credit_id']);
        $route = $sis->sql->one('sis_academic_credit_streams', ['id' => $credit->value]);
        $offeringLink = $sis->sql->one('sis_enrollment_section_versions', ['id' => $f->enrollment->value]);
        self::assertNotNull($offeringLink);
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
        $sis->sql->execute('DELETE FROM sis_academic_credit_streams WHERE id = ?', [$credit->value]);
        $sis->sql->execute('DELETE FROM sis_enrollment_section_versions WHERE id = ?', [$f->enrollment->value]);
        try {
            $service->receipt(...[...$record, $operation]);
            self::fail('The archived CEU receipt was returned without the original academic route.');
        } catch (RecordNotFoundException) {
            self::assertSame('needs_reconciliation', $repair->run($f->enrollment, $credit, false, 500));
        }
        self::assertSame('applied', $repair->run($f->enrollment, $credit, true, 500));
        self::assertSame('ready', $repair->run($f->enrollment, $credit, false, 500));
        self::assertSame($route, $sis->sql->one('sis_academic_credit_streams', ['id' => $credit->value]));
        self::assertSame($offeringLink, $sis->sql->one('sis_enrollment_section_versions', [
            'id' => $f->enrollment->value,
        ]));
        self::assertSame($receipt, $service->receipt(...[...$record, $operation]));
        self::assertSame($chronology, $service->history(...$record));
        self::assertSame($currentRecord, $f->records()->record($f->student));
        self::assertSame($replacement->id->value, $sis->registration->enrollment($f->student, $section)?->id->value);

        $this->expectException(CorruptHistoryException::class);
        $archive->acceptHistorical(ArchivedCeuAwardWasCorrected::occur(
            $id,
            array_replace($payload, [
                'decision_id' => EntityId::generate()->value,
                'previous_decision_id' => $operation->value,
            ]),
            ['__aggregate_type' => ArchivedCeuAward::STREAM],
        )->withPlayhead(2));
    }

    public function testRemovedCeuPageValidatesItsBoundaryAndNextAttempt(): void
    {
        $fixture = $this->fixture();
        $sis = $fixture->sis;
        $section = $fixture->offering->section->id;
        $ids = [];
        for ($index = 0; $index < 21; $index++) {
            $fixture->confirm($fixture->review(0));
            $fixture->confirm($fixture->review(null));
            $sis->service->drop($fixture->student, $section);
            $ids[] = $sis->sql->one('sis_academic_credit_streams', [
                'enrollment_id' => $fixture->enrollment->value,
            ])['id'];
            if ($index < 20) {
                $fixture->enrollment = $sis->service->register($fixture->student, $section, true)->id;
            }
        }
        rsort($ids, SORT_STRING);
        $first = $fixture->service->records($fixture->student, removed: true);
        self::assertSame(array_slice($ids, 0, 20), array_column($first['items'], 'id'));
        self::assertSame($ids[19], $first['next_after']);
        $second = $fixture->service->records($fixture->student, new EntityId($ids[19]), true);
        self::assertSame([$ids[20]], array_column($second['items'], 'id'));
        try {
            $fixture->service->records($sis->student()->id, new EntityId($ids[19]), true);
            self::fail('Another student accepted the removed attempt as a cursor.');
        } catch (RecordNotFoundException) {
            self::assertNull($second['next_after']);
        }
        $sis->sql->update('sis_academic_credit_streams', ['earned_ceus' => '{}'], ['id' => $ids[20]]);
        $this->expectException(CorruptHistoryException::class);
        $fixture->service->records($fixture->student, removed: true);
    }

    public function testCurrentCeuPageKeepsSparseContinuationsAndValidatesTheNextAttempt(): void
    {
        $fixture = $this->fixture();
        $sis = $fixture->sis;
        $window = $sis->windowPolicies();
        $review = $window->review($sis->term, new RegistrationWindow(new DateRange(
            $sis->clock->now()->modify('-1 day'),
            $sis->clock->now()->modify('+1 day'),
        ), 25), 0, 'Approve a fictional registration window for the CEU worklist.');
        $window->publish($sis->term, $review['review_token']);
        $ids = [$fixture->credit->value];
        for ($index = 0; $index < 20; $index++) {
            $enrollment = $sis->service->register($fixture->student, $sis->section()->id);
            $ids[] = $sis->sql->one('sis_academic_credit_streams', ['enrollment_id' => $enrollment->id->value])['id'];
        }
        rsort($ids, SORT_STRING);
        $first = $fixture->service->records($fixture->student);
        self::assertSame($ids[19], $first['next_after']);
        $last = $fixture->service->records($fixture->student, new EntityId($ids[19]));
        self::assertNull($last['next_after']);
        self::assertSame(
            [$fixture->credit->value],
            array_column([...$first['items'], ...$last['items']], 'id'),
        );

        $sis->sql->update('sis_academic_credit_streams', ['earned_ceus' => '{}'], ['id' => $ids[20]]);
        $this->expectException(CorruptHistoryException::class);
        $fixture->service->records($fixture->student);
    }

    public function testCorrectionHistoryRetainsTheOriginalPageBoundaryAfterAConcurrentCorrection(): void
    {
        $fixture = $this->fixture();
        $sis = $fixture->sis;
        $award = new EntityId($fixture->confirm($fixture->review(0))['operation_id']);
        $fixture->confirm($fixture->review(null));
        $section = $fixture->offering->section->id;
        $sis->service->drop($fixture->student, $section);
        $service = new ArchivedCeuCorrectionService(
            $fixture->service,
            EventStoreFixture::history($sis->connection->queryBuilder()),
            $sis->transactions,
            $sis->audit,
            new ReviewProof($sis->dropCipher, $sis->clock),
        );
        $scope = [$fixture->student, $section, $fixture->enrollment, $award];
        self::assertSame([], $service->history(...$scope)['items']);
        $completion = $service->view(...$scope)['original']['completed_on'];
        $earlier = (new \DateTimeImmutable($completion))->modify('-1 day')->format('Y-m-d');
        $record = static function (int $version) use ($scope, $service, $completion): void {
            $amount = $version + 1;
            $reason = 'Fictional correction for the archive.';
            $plan = $service->review(...[...$scope, $version, $amount, $completion, $reason]);
            $service->confirm(...[
                ...$scope,
                new EntityId($plan['operation_id']),
                $version,
                $amount,
                $completion,
                $reason,
                $plan['review_token'],
            ]);
        };
        $reason = 'Fictional evidence of an earlier completion date.';
        $dateReview = $service->review(...[...$scope, 0, 0, $earlier, $reason]);
        $dateReceipt = $service->confirm(...[
            ...$scope,
            new EntityId($dateReview['operation_id']),
            0,
            0,
            $earlier,
            $reason,
            $dateReview['review_token'],
        ]);
        self::assertSame($completion, $dateReceipt['before']['completed_on']);
        self::assertSame($earlier, $dateReceipt['after']['completed_on']);
        self::assertSame(0, $dateReceipt['after']['earned_milli']);
        self::assertSame([], $fixture->records()->record($fixture->student));
        for ($version = 1; $version < 21; $version++) {
            $record($version);
        }
        $first = $service->history(...$scope);
        self::assertSame(range(1, 20), array_column($first['items'], 'version'));
        self::assertIsString($first['next_cursor']);
        self::assertSame(21, $first['through_version']);

        $record(21);
        $second = $service->history(...[...$scope, $first['next_cursor']]);
        self::assertSame([21], array_column($second['items'], 'version'));
        self::assertSame(22, $second['version']);
        self::assertSame(21, $second['through_version']);
        self::assertNull($second['next_cursor']);

        $latestFirst = $service->history(...$scope);
        $latestSecond = $service->history(...[...$scope, $latestFirst['next_cursor']]);
        self::assertSame([21, 22], array_column($latestSecond['items'], 'version'));
        self::assertSame(22, $latestSecond['through_version']);
    }
}
