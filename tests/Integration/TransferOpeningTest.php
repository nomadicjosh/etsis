<?php

declare(strict_types=1);

namespace Tests\Integration;

use DateTimeImmutable;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transfer\Service\TransferService;
use Domain\Transfer\ValueObject\AwardChange;
use Domain\Transfer\ValueObject\TransferRevision;
use Domain\Student\StudentProgram;
use HiatusFixture;
use Infrastructure\Persistence\Repository\SqlTransferCatalogRepository;
use Infrastructure\Persistence\Repository\SqlTransferRepository;
use Infrastructure\Persistence\Repository\SqlStudentRecordRepository;
use Infrastructure\Persistence\Repository\SqlWorkPursuitRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TransferAwardFixture;

final class TransferOpeningTest extends TestCase
{
    private function fixture(): TransferAwardFixture
    {
        require_once dirname(__DIR__) . '/Support/TransferAwardFixture.php';
        $h = new HiatusFixture();
        return new TransferAwardFixture($h->sis, $h->cipher);
    }

    private function service(TransferAwardFixture $t, ?AuditTrail $audit = null): TransferService
    {
        $s = $t->sis;
        return new TransferService(
            new SqlTransferRepository($s->sql, $s->gradeCatalog()),
            $s->registration,
            $s->admissions,
            $s->access,
            $s->transactions,
            $audit ?? $s->audit,
            new SqlTransferCatalogRepository($s->sql, $s->gradeCatalog()),
            $s->transferCredits(),
        );
    }

    private function award(
        TransferAwardFixture $t,
        ?AuditTrail $audit = null,
        string $completed = '2026-05-02',
        ?EntityId $assignment = null,
    ): EntityId {
        return $this->service($t, $audit)->award($t->request(
            $t->courseVersion,
            $completed,
            assignment: $assignment
        ));
    }

    /** Hash the complete small fictional database, including coupled academic/catalog/financial facts. */
    private function snapshot(TransferAwardFixture $t): string
    {
        $tables = $t->sis->connection->listTables();
        sort($tables);
        $rows = [];
        foreach ($tables as $table) {
            $rows[$table] = $t->sis->sql->rows($table);
        }
        return hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR));
    }

    public static function finalChanges(): array
    {
        return array_combine(
            ['projection', 'routing', 'superseded', 'equivalency', 'institution', 'term', 'pursuit', 'grading'],
            array_map(static fn(string $name): array => [$name], [
                'projection', 'routing', 'superseded', 'equivalency', 'institution', 'term', 'pursuit', 'grading',
            ]),
        );
    }

    #[DataProvider('finalChanges')]
    public function testNewAwardCannotCompleteAfterItsAcceptedFactsOrSourcesChange(string $change): void
    {
        $t = $this->fixture();
        $calls = 0;
        $audit = $this->createStub(AuditTrail::class);
        $onAudit = function ($actor, $action, $credit) use ($t, $change, &$calls): void {
            self::assertSame('transfer.awarded', $action);
            $calls++;
            $s = $t->sis;
            $row = $s->sql->one('sis_academic_credits', ['id' => $credit->value]);
            if ($change === 'projection') {
                $s->sql->update(
                    'sis_academic_credits',
                    ['course_title' => 'Fictional changed title'],
                    ['id' => $credit->value]
                );
            } elseif ($change === 'routing') {
                $s->sql->execute('DELETE FROM sis_transfer_credit_streams WHERE id = ?', [$row['source_id']]);
            } elseif ($change === 'superseded') {
                $award = new EntityId($row['source_id']);
                $decision = new AwardChange('void', null, null, 'Fictional intervening genuine void.');
                $service = $t->service();
                $review = $service->preview($t->student, $award, $decision);
                $service->confirm(
                    $t->student,
                    $award,
                    new EntityId($review['operation_id']),
                    $decision,
                    $review['revision'],
                    $review['review_token'],
                );
            } elseif ($change === 'equivalency') {
                $s->sql->update(
                    'sis_transfer_equivalencies',
                    ['credits_milli' => 4000],
                    ['id' => $t->equivalency->id->value]
                );
            } elseif ($change === 'institution') {
                $s->sql->update(
                    'sis_external_institutions',
                    ['name' => 'Fictional renamed source'],
                    ['id' => $t->equivalency->externalInstitutionId->value]
                );
            } elseif ($change === 'term') {
                $s->sql->update('sis_terms', ['code' => '27/SP'], ['id' => $s->term->value]);
            } elseif ($change === 'pursuit') {
                $s->sql->update(
                    'sis_student_programs',
                    ['status' => 'closed'],
                    ['student_id' => $t->student->value]
                );
            } else {
                $s->gradeScale([['code' => 'TR', 'min_score_milli' => 0, 'max_score_milli' => 100000,
                    'points_milli' => 1000, 'passes' => true, 'counts_gpa' => true]]);
            }
        };
        $audit->method('record')->willReturnCallback($onAudit);
        $before = $this->snapshot($t);
        try {
            $this->award($t, $audit);
            self::fail('The new transfer award reported success with changed accepted facts or setup.');
        } catch (ConcurrentModificationException | CorruptHistoryException | ValidationException) {
            self::assertSame(1, $calls);
            self::assertSame($before, $this->snapshot($t));
        }
    }

    public function testOpeningRetryCannotSilentlySelectADifferentReceivingPursuit(): void
    {
        $t = $this->fixture();
        $other = $this->otherPursuit($t);
        $primary = $t->sis->workPursuits()->activePursuit($t->student);
        $this->award($t, assignment: $other->id);
        $before = $this->snapshot($t);
        try {
            $this->award($t, assignment: $primary);
            self::fail('A retry silently accepted a different receiving pursuit.');
        } catch (ConcurrentModificationException) {
            self::assertSame($before, $this->snapshot($t));
        }
    }

    public function testOpeningRetryKeepsItsSelectedPursuitAfterGenuineAttributionCorrection(): void
    {
        $t = $this->fixture();
        $s = $t->sis;
        $other = $this->otherPursuit($t);
        $primary = $s->workPursuits()->activePursuit($t->student);
        $credit = $this->award($t, assignment: $other->id);
        $work = $s->workPursuits();
        $review = $work->review(
            $t->student,
            $credit,
            $primary,
            'correct_attribution',
            'Fictional reviewed correction to the receiving pursuit.'
        );
        $work->commit($t->student, $credit, $review['review_token']);
        $status = $s->programStatusService();
        $revision = hash('sha256', json_encode([
            $other->id->value, $other->studentId->value, $other->programId->value,
            $other->entryTermId->value, $other->status,
        ], JSON_THROW_ON_ERROR));
        $close = $status->review($t->student, $other->id, false, $revision, 'Fictional completed pursuit closure.');
        $status->commit($t->student, $other->id, $close['review_token']);

        self::assertSame($credit->value, $this->award($t, assignment: $other->id)->value);
        self::assertSame(
            $primary->value,
            $s->workPursuitLedger()->load($credit)->projection()['owner_assignment_id']
        );
        // Successful original retries may add the existing operational audit, never change academic facts.
        self::assertSame(
            2,
            $s->workPursuitLedger()->load($credit)->playhead()
        );
        try {
            $before = $this->snapshot($t);
            $this->award($t, assignment: $primary);
            self::fail('The current attribution was mistaken for the original receiving instruction.');
        } catch (ConcurrentModificationException) {
            self::assertSame($before, $this->snapshot($t));
        }
    }

    public function testNewAwardRejectsClosedAndOtherStudentPursuitsWithoutWrites(): void
    {
        $t = $this->fixture();
        $other = $this->otherPursuit($t);
        $t->sis->sql->update('sis_student_programs', ['status' => 'closed'], ['id' => $other->id->value]);
        $foreignStudent = $t->sis->student()->id;
        $foreign = $t->sis->workPursuits()->activePursuit($foreignStudent);
        foreach ([$other->id, $foreign] as $invalid) {
            $before = $this->snapshot($t);
            try {
                $this->award($t, assignment: $invalid);
                self::fail('A new award used a closed or different student pursuit.');
            } catch (ValidationException) {
                self::assertSame($before, $this->snapshot($t));
            }
        }
    }

    public function testOpeningPursuitMetadataIsProtectedAndEarlierAbsenceStaysUnknown(): void
    {
        $t = $this->fixture();
        $id = new \Domain\Transfer\ValueObject\TransferCreditId($t->award->value);
        $events = \EventStoreFixture::framework($t->sis->connection->queryBuilder())->getAggregateHistoryFor($id);
        $original = iterator_to_array($events)[0];
        $registry = new \Infrastructure\EventSourcing\HistoricalSchemaRegistry();
        $before = $this->snapshot($t);
        $known = \Domain\Transfer\TransferCredit::root($id);
        $known->acceptHistorical($original);
        self::assertSame($t->sis->workPursuits()->activePursuit($t->student)->value, $known->originalAssignmentId());
        // Pure replay of the earlier event contract; never persisted as invented earlier history.
        $earlier = \Domain\Transfer\Event\TransferCreditWasEstablished::occur(
            $id,
            $original->payload(),
            ['__aggregate_type' => 'transfer_credit', 'course_version_id' => $t->courseVersion->value]
        )->withPlayhead(1);
        $registry->describe($earlier);
        $unknown = \Domain\Transfer\TransferCredit::root($id);
        $unknown->acceptHistorical($earlier);
        self::assertNull($unknown->originalAssignmentId());
        self::assertNull($unknown->originalOpeningRequest());
        foreach (['invalid', 17, null] as $invalid) {
            $bad = \Domain\Transfer\Event\TransferCreditWasEstablished::occur(
                $id,
                $original->payload(),
                ['__aggregate_type' => 'transfer_credit', 'receiving_assignment_id' => $invalid]
            )->withPlayhead(1);
            try {
                $registry->describe($bad);
                self::fail('Invalid receiving-pursuit metadata entered protected storage.');
            } catch (CorruptHistoryException) {
                self::assertSame($before, $this->snapshot($t));
            }
        }
    }

    public function testAnAcceptedOpeningCanBeRecoveredAfterItsCatalogChanges(): void
    {
        $t = $this->fixture();
        $instruction = $t->request($t->courseVersion, '2026-05-02');
        $service = $this->service($t);
        $credit = $service->award($instruction);
        $t->sis->sql->update('sis_external_institutions', [
            'name' => 'Fictional genuinely revised catalog label',
        ], ['id' => $t->equivalency->externalInstitutionId->value]);
        $before = [$t->sis->sql->rows('sis_history_events'), $t->sis->sql->rows('sis_academic_credits')];
        self::assertSame($credit->value, $service->award($instruction)->value);
        self::assertSame(
            $before,
            [$t->sis->sql->rows('sis_history_events'), $t->sis->sql->rows('sis_academic_credits')]
        );
    }

    public function testAnAcceptedOpeningCannotPretendAChangedGradeRankIsAnOriginalRetry(): void
    {
        $t = $this->fixture();
        $instruction = $t->request($t->courseVersion, '2026-05-02');
        $service = $this->service($t);
        $service->award($instruction);
        $instruction = $t->request($t->courseVersion, '2026-05-02', gradeRank: 4);
        $before = $this->snapshot($t);
        try {
            $service->award($instruction);
            self::fail('A different grade-rank instruction was reported as an original acceptance.');
        } catch (ConcurrentModificationException) {
            self::assertSame($before, $this->snapshot($t));
        }
    }

    public static function changedOpeningInputs(): array
    {
        return array_map(static fn(string $field): array => [$field], [
            'student', 'equivalencyId', 'institution', 'term', 'completedOn',
            'gradeRank', 'revision', 'courseVersion', 'assignment', 'actor',
        ]);
    }

    #[DataProvider('changedOpeningInputs')]
    public function testAnOriginalConfirmationCannotAcknowledgeChangedInputsOrActor(string $field): void
    {
        $t = $this->fixture();
        $instruction = $t->request($t->courseVersion, '2026-05-02');
        $this->service($t)->award($instruction);
        $values = get_object_vars($instruction);
        if ($field === 'actor') {
            $t->sis->access->actor = $t->sis->user();
        } else {
            $values[$field] = match ($field) {
                'student' => $t->sis->student()->id,
                'completedOn' => new DateTimeImmutable('2026-05-03'),
                'gradeRank' => 4,
                'revision' => str_repeat('0', 64),
                default => EntityId::generate(),
            };
        }
        $different = new \Domain\Transfer\ValueObject\TransferAwardRequest(...$values);
        $before = $this->snapshot($t);
        try {
            $this->service($t)->award($different);
            self::fail('A changed instruction or actor reused an original confirmation.');
        } catch (ConcurrentModificationException) {
            self::assertSame($before, $this->snapshot($t));
        }
    }

    public function testOriginalOpeningReceiptPreservesALaterVoidAndChangedCatalog(): void
    {
        $t = $this->fixture();
        $instruction = $t->openingRequest;
        $change = new AwardChange('void', null, null, 'Fictional duplicate coursework void.');
        $review = $t->service()->preview($t->student, $t->award, $change);
        $t->service()->confirm(
            $t->student,
            $t->award,
            new EntityId($review['operation_id']),
            $change,
            $review['revision'],
            $review['review_token']
        );
        $t->sis->sql->update('sis_external_institutions', ['name' => 'Fictional later catalog name'], [
            'id' => $t->equivalency->externalInstitutionId->value,
        ]);
        $before = [$t->sis->sql->rows('sis_history_events'), $t->sis->sql->rows('sis_academic_credits')];
        self::assertSame($t->credit->value, $this->service($t)->award($instruction)->value);
        self::assertSame('V', $t->sis->sql->one('sis_academic_credits', ['id' => $t->credit->value])['status']);
        self::assertSame(
            $before,
            [$t->sis->sql->rows('sis_history_events'), $t->sis->sql->rows('sis_academic_credits')]
        );
    }

    public function testAwardReadBackReturnsTheAcceptedCreditAndRecordsNothing(): void
    {
        $t = $this->fixture();
        $instruction = $t->request($t->courseVersion, '2026-05-02');
        $before = $this->snapshot($t);
        try {
            $this->service($t)->awarded($instruction);
            self::fail('An award that was never accepted was read back.');
        } catch (\Domain\Shared\Exception\RecordNotFoundException) {
            self::assertSame($before, $this->snapshot($t));
        }
        $credit = $this->service($t)->award($instruction);
        $after = $this->snapshot($t);
        self::assertSame($credit->value, $this->service($t)->awarded($instruction)->value);
        self::assertSame($after, $this->snapshot($t));
        self::assertSame($t->credit->value, $this->service($t)->awarded($t->openingRequest)->value);
        $values = get_object_vars($instruction);
        $values['gradeRank'] = 4;
        try {
            $this->service($t)->awarded(new \Domain\Transfer\ValueObject\TransferAwardRequest(...$values));
            self::fail('A changed instruction read back an original award.');
        } catch (ConcurrentModificationException) {
            self::assertSame($after, $this->snapshot($t));
        }
        $t->sis->access->actor = $t->sis->user();
        $after = $this->snapshot($t);
        try {
            $this->service($t)->awarded($instruction);
            self::fail('Another registrar read back an original award.');
        } catch (ConcurrentModificationException) {
            self::assertSame($after, $this->snapshot($t));
        }
    }

    public function testReceiptVerificationFailureCannotAcknowledgeAnAcceptedOpening(): void
    {
        $t = $this->fixture();
        $t->sis->sql->update('sis_history_operations', ['sealed_receipt' => 'Fictional corrupted receipt'], [
            'id' => $t->openingRequest->operation->value,
        ]);
        $before = $this->snapshot($t);
        try {
            $this->service($t)->award($t->openingRequest);
            self::fail('An invalid operation receipt reported an accepted original confirmation.');
        } catch (CorruptHistoryException) {
            self::assertSame($before, $this->snapshot($t));
        }
    }

    public function testReceiptDamageDuringAuditRollsBackANewOpeningAndAnOriginalRetry(): void
    {
        foreach ([false, true] as $retry) {
            $t = $this->fixture();
            $instruction = $retry ? $t->openingRequest : $t->request($t->courseVersion, '2026-05-02');
            $audit = $this->createStub(AuditTrail::class);
            $audit->method('record')->willReturnCallback(static function () use ($t, $instruction): void {
                $t->sis->sql->update('sis_history_operations', ['sealed_receipt' => 'Fictional audit-time damage'], [
                    'id' => $instruction->operation->value,
                ]);
            });
            $before = $this->snapshot($t);
            try {
                $this->service($t, $audit)->award($instruction);
                self::fail('Receipt damage during audit reported successful opening completion.');
            } catch (CorruptHistoryException) {
                self::assertSame($before, $this->snapshot($t));
            }
        }
    }

    public function testOpeningReceiptReplayUsesTheSuppliedHistoryBudget(): void
    {
        $t = $this->fixture();
        $change = new AwardChange('amend', 4000, 'B', 'Fictional later accepted correction for budget review.');
        $review = $t->service()->preview($t->student, $t->award, $change);
        $t->service()->confirm(
            $t->student,
            $t->award,
            new EntityId($review['operation_id']),
            $change,
            $review['revision'],
            $review['review_token']
        );
        $before = $this->snapshot($t);
        try {
            $t->sis->transferCredits()->openingReceipt(
                $t->openingRequest,
                $t->sis->access->actor,
                new HistoryReadBudget(maximumEvents: 1)
            );
            self::fail('Original-confirmation replay ignored its finite history allowance.');
        } catch (HistoryReadLimitException) {
            self::assertSame($before, $this->snapshot($t));
        }
    }

    public function testMalformedOpeningFingerprintsCannotEnterProtectedHistory(): void
    {
        $t = $this->fixture();
        $id = new \Domain\Transfer\ValueObject\TransferCreditId($t->award->value);
        $history = \EventStoreFixture::framework($t->sis->connection->queryBuilder())->getAggregateHistoryFor($id);
        $original = iterator_to_array($history)[0];
        $registry = new \Infrastructure\EventSourcing\HistoricalSchemaRegistry();
        $before = $this->snapshot($t);
        foreach ([null, 17, 'Fictional invalid request fingerprint'] as $bad) {
            $event = \Domain\Transfer\Event\TransferCreditWasEstablished::occur(
                $id,
                $original->payload(),
                [
                    '__aggregate_type' => 'transfer_credit',
                    'receiving_assignment_id' => $original->metaParam('receiving_assignment_id'),
                    'opening_request' => $bad,
                ]
            )->withPlayhead(1);
            try {
                $registry->describe($event);
                self::fail('Invalid original-request metadata was accepted by protected storage.');
            } catch (CorruptHistoryException) {
                self::assertSame($before, $this->snapshot($t));
            }
        }
    }

    public function testFutureCompletionCannotCreateEarnedTransferCredit(): void
    {
        $t = $this->fixture();
        $before = $this->snapshot($t);
        try {
            $this->award($t, completed: $t->sis->clock->now()->modify('+1 day')->format('Y-m-d'));
            self::fail('A future course completion was posted as an earned transfer award.');
        } catch (ValidationException) {
            self::assertSame($before, $this->snapshot($t));
        }
    }

    /** A genuine program policy publication; the earlier fixture award retains its unknown older grade policy. */
    private function scale(TransferAwardFixture $t, int $points, ?EntityId $program = null): array
    {
        return $t->sis->gradeScale([['code' => 'TR', 'min_score_milli' => 0, 'max_score_milli' => 100000,
            'points_milli' => $points, 'passes' => true, 'counts_gpa' => true]], $program);
    }

    private function otherPursuit(TransferAwardFixture $t): StudentProgram
    {
        $program = EntityId::generate();
        $t->sis->sql->insert('sis_programs', [
            'id' => $program->value, 'code' => 'FICTIONAL.OTHER', 'title' => 'Fictional additional program',
        ]);
        $p = new StudentProgram(EntityId::generate(), $t->student, $program, $t->sis->term);
        // Explicit untracked current-state fixture; no fabricated assignment history.
        new SqlStudentRecordRepository($t->sis->sql)->addAssignment($p);
        return $p;
    }

    public function testSelectedPursuitDeterminesTheGradeWithTwoDifferentProgramPolicies(): void
    {
        $t = $this->fixture();
        $s = $t->sis;
        $primary = $s->programStatusLedger()->primaryAssignment($s->admissions->student($t->student));
        $other = $this->otherPursuit($t);
        $this->scale($t, 3000, $primary->programId);
        $this->scale($t, 4000, $other->programId);
        $first = $this->award($t);
        $second = $this->award($t, completed: '2026-05-03', assignment: $other->id);
        self::assertSame(
            9000,
            $s->transferCredits()->auditFacts($first, $t->student)['credit']['grade_points_milli']
        );
        self::assertSame(
            12000,
            $s->transferCredits()->auditFacts($second, $t->student)['credit']['grade_points_milli']
        );
        $scopes = new SqlWorkPursuitRepository($s->sql);
        self::assertSame($primary->id->value, $scopes->projection($first)['owner_assignment_id']);
        self::assertSame($other->id->value, $scopes->projection($second)['owner_assignment_id']);
    }

    public function testAnUnrelatedProgramPublicationDoesNotChangeTheAcceptedPursuitGrade(): void
    {
        $t = $this->fixture();
        $s = $t->sis;
        $primary = $s->programStatusLedger()->primaryAssignment($s->admissions->student($t->student));
        $other = $this->otherPursuit($t);
        $this->scale($t, 3000, $primary->programId);
        $this->scale($t, 4000, $other->programId);
        $audit = $this->createStub(AuditTrail::class);
        $audit->method('record')->willReturnCallback(function () use ($t, $other): void {
            $this->scale($t, 5000, $other->programId);
        });
        $credit = $this->award($t, $audit);
        self::assertSame(
            9000,
            $s->transferCredits()->auditFacts($credit, $t->student)['credit']['grade_points_milli']
        );
    }

    public function testOpeningRetryPreservesLaterCreditCorrectionAndClosedPursuit(): void
    {
        $t = $this->fixture();
        $service = $t->service();
        $change = new AwardChange('amend', 4000, 'B', 'Fictional later accepted correction.');
        $review = $service->preview($t->student, $t->award, $change);
        $service->confirm(
            $t->student,
            $t->award,
            new EntityId($review['operation_id']),
            $change,
            $review['revision'],
            $review['review_token']
        );
        $t->sis->sql->update('sis_student_programs', ['status' => 'closed'], ['student_id' => $t->student->value]);
        $before = [$t->sis->sql->rows('sis_history_events'), $t->sis->sql->rows('sis_academic_credits')];
        self::assertSame($t->credit->value, $this->award($t, completed: '2026-05-01')->value);
        self::assertSame(
            $before,
            [$t->sis->sql->rows('sis_history_events'), $t->sis->sql->rows('sis_academic_credits')]
        );
    }

    public function testGradeLookupSharesTheSuppliedHistoryLimitWithoutWriting(): void
    {
        $t = $this->fixture();
        $this->scale($t, 3000);
        $this->scale($t, 4000);
        $before = $this->snapshot($t);
        try {
            $t->sis->gradeCatalog()->byCode('TR', $t->student, budget: new HistoryReadBudget(maximumEvents: 1));
            self::fail('Grade selection ignored the command replay limit.');
        } catch (HistoryReadLimitException) {
            self::assertSame($before, $this->snapshot($t));
        }
    }

    public function testRetainedGradePublicationCannotBypassItsReplayAllowance(): void
    {
        $t = $this->fixture();
        $this->scale($t, 3000);
        $this->scale($t, 4000);
        $scales = $t->sis->gradingScales();
        $version = new EntityId($scales->resolve()['version_id']);
        $before = $this->snapshot($t);
        try {
            $scales->publication(null, $version, new HistoryReadBudget(maximumEvents: 1));
            self::fail('The retained grading publication escaped its replay allowance.');
        } catch (HistoryReadLimitException) {
            self::assertSame($before, $this->snapshot($t));
        }
    }
}
