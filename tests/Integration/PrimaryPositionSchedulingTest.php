<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Exception\{AccessDeniedException, ConcurrentModificationException, ValidationException};
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\PrimarySchedulingFixture;

final class PrimaryPositionSchedulingTest extends TestCase
{
    private function fixture(bool $current = true): PrimarySchedulingFixture
    {
        require_once dirname(__DIR__) . '/Support/PrimarySchedulingFixture.php';
        return new PrimarySchedulingFixture($current);
    }

    public function testARealScheduledDecisionSwitchesCurrentReadsOnItsDateWithoutAnotherWrite(): void
    {
        $f = $this->fixture();
        $tables = ['sis_persons', 'users', 'sis_access_user_roles', 'sis_employees', 'sis_employee_positions'];
        $before = array_map($f->s->sql->rows(...), $tables);
        $r = $f->review($f->two);
        $saved = $f->confirm($r);
        $context = $f->s->primaryPositions()->get($f->employee);
        self::assertSame($f->one->value, $context['selection']['id']);
        self::assertSame($f->two->value, $context['scheduled']['selection']['id']);
        self::assertSame(2, $context['version']);
        self::assertSame(1, $context['designation_version']);
        $events = $f->s->sql->rows('sis_history_events');
        $projection = $f->s->sql->rows('sis_primary_positions');
        $f->s->clock->time = new \DateTimeImmutable('2026-09-01T00:00:00Z');
        $current = $f->s->primaryPositions()->get($f->employee);
        self::assertSame($f->two->value, $current['selection']['id']);
        self::assertNull($current['scheduled']);
        self::assertSame(2, $current['designation_version']);
        self::assertSame($projection, $f->s->sql->rows('sis_primary_positions'));
        self::assertSame($events, $f->s->sql->rows('sis_history_events'));
        self::assertSame($before, array_map($f->s->sql->rows(...), $tables));
        $f->immediate($f->one);
        $events = $f->s->sql->rows('sis_history_events');
        self::assertSame($saved, $f->confirm($r));
        self::assertSame($f->one->value, $f->s->primaryPositions()->get($f->employee)['selection']['id']);
        self::assertSame($events, $f->s->sql->rows('sis_history_events'));
    }

    public function testFirstFutureChoiceDoesNotInventAnEarlierCurrentOrClearedDesignation(): void
    {
        $f = $this->fixture(false);
        $f->confirm($f->review($f->two));
        $context = $f->s->primaryPositions()->get($f->employee);
        self::assertSame('unrecorded', $context['status']);
        self::assertSame(1, $context['version']);
        $evidence = $f->s->primaryPositionLedger()->approvalEvidence($f->employee, new HistoryReadBudget());
        self::assertSame(0, $evidence['designation_version']);
        self::assertSame('unrecorded', $evidence['status']);
        $f->confirm($f->review(null, null, 'cancelled'));
        $cancelled = $f->s->primaryPositions()->get($f->employee);
        self::assertSame('unrecorded', $cancelled['status']);
        self::assertSame(0, $cancelled['designation_version']);
    }

    public function testReplacementAndCancellationPreserveBothPlansAndNeverRestoreAnOldRetry(): void
    {
        $f = $this->fixture();
        $original = $f->review($f->two);
        $saved = $f->confirm($original);
        $f->confirm($f->review($f->two, '2026-10-01'));
        $f->confirm($f->review(null, null, 'cancelled'));
        self::assertNull($f->s->primaryPositions()->get($f->employee)['scheduled']);
        self::assertSame($saved, $f->confirm($original));
        self::assertNull($f->s->primaryPositions()->get($f->employee)['scheduled']);
        $history = $f->s->primaryPositions()->history($f->employee)['items'];
        self::assertSame(['scheduled', 'scheduled', 'cancelled'], array_column(array_slice($history, 1), 'action'));
        self::assertSame(
            ['2026-09-01', '2026-10-01', '2026-10-01'],
            array_column(array_slice($history, 1), 'effective_on')
        );
    }

    public function testAPlannedClearIsEffectiveOnlyFromItsActualCalendarDate(): void
    {
        $f = $this->fixture();
        $f->confirm($f->review(null));
        self::assertSame('current', $f->s->primaryPositions()->get($f->employee)['status']);
        $f->s->clock->time = new \DateTimeImmutable('2026-09-01T00:00:00Z');
        self::assertSame('cleared', $f->s->primaryPositions()->get($f->employee)['status']);
        $this->expectException(ValidationException::class);
        $f->review(null, null, 'cancelled');
    }

    public function testASecondFuturePlanAfterTheFirstTakesEffectKeepsTheCorrectCurrentBase(): void
    {
        $f = $this->fixture();
        $f->confirm($f->review($f->two));
        $f->s->clock->time = new \DateTimeImmutable('2026-09-02T12:00:00Z');
        $f->confirm($f->review($f->one, '2026-10-01'));
        self::assertSame($f->two->value, $f->s->primaryPositions()->get($f->employee)['selection']['id']);
        $f->confirm($f->review(null, null, 'cancelled'));
        self::assertSame($f->two->value, $f->s->primaryPositions()->get($f->employee)['selection']['id']);
    }

    public function testChangedOrEndedAppointmentsRequireReviewOnTheEffectiveDate(): void
    {
        $f = $this->fixture();
        $f->confirm($f->review($f->two));
        $f->s->positions()->end($f->employee, $f->two, 1, '2026-08-31', 'Fictional later closure.');
        $f->s->clock->time = new \DateTimeImmutable('2026-09-01T00:00:00Z');
        self::assertSame('ended', $f->s->primaryPositions()->get($f->employee)['status']);
        self::assertSame('ended', $f->s->primaryPositionLedger()->approvalEvidence(
            $f->employee,
            new HistoryReadBudget()
        )['status']);
    }

    public static function movements(): iterable
    {
        foreach (['expiry', 'midnight', 'appointment', 'current', 'authority', 'reason'] as $change) {
            yield $change => [$change];
        }
    }

    #[DataProvider('movements')]
    public function testChangedOrExpiredReviewCannotPublishASchedule(string $change): void
    {
        $f = $this->fixture();
        $r = $f->review($f->two);
        switch ($change) {
            case 'expiry':
                $f->s->clock->time = $f->s->clock->time->modify('+20 minutes');
                break;
            case 'midnight':
                $f->s->clock->time = $f->s->clock->time->setTime(23, 59, 0);
                $r = $f->review($f->two);
                $f->s->clock->time = $f->s->clock->time->modify('+2 minutes');
                break;
            case 'appointment':
                $f->s->positions()->end($f->employee, $f->two, 1, '2026-12-31', 'Fictional later agreement.');
                break;
            case 'current':
                $f->immediate(null);
                break;
            case 'authority':
                $f->s->access->staff = false;
                $f->s->access->grants = ['sis:hr:manage'];
                break;
            case 'reason':
                $r['args'][7] = 'Fictional changed instruction.';
                break;
        }
        $before = $f->s->sql->rows('sis_history_events');
        try {
            $f->confirm($r);
            self::fail('A stale or changed review recorded a future primary change.');
        } catch (AccessDeniedException | ConcurrentModificationException | ValidationException) {
            self::assertSame($before, $f->s->sql->rows('sis_history_events'));
        }
    }
    public function testEarlierTimeApprovalRetainsItsObservedDesignationAfterTheScheduledDate(): void
    {
        $f = $this->fixture();
        $s = $f->s;
        $policies = $s->timeApprovalPolicies();
        $current = $policies->view();
        $review = $policies->review(
            array_replace($current['rules'], ['require_primary_position' => true]),
            $current['version'],
            'Fictional required primary approval policy.'
        );
        $policies->publish(
            new \Domain\Shared\ValueObject\EntityId($review['publication_id']),
            $review['rules'],
            $review['version'],
            $review['reason'],
            $review['review_token']
        );
        $f->confirm($f->review($f->two));
        $time = $s->timesheetService();
        $entry = $time->submit(
            $f->employee,
            new \Domain\Scheduling\TimeSlot(
                new \DateTimeImmutable('2026-08-10T09:00:00-07:00'),
                new \DateTimeImmutable('2026-08-10T10:00:00-07:00')
            ),
            \Domain\Shared\ValueObject\EntityId::generate(),
            $f->two,
            1
        );
        $revision = $time->entryDetails($entry->id)['time_review']['revision'];
        $time->decide($entry->id, true, 0, $revision);
        $retained = $time->entryDetails($entry->id)['time_review'];
        self::assertSame('current', $retained['primary_position']['status']);
        $events = $s->sql->rows('sis_history_events');
        $s->clock->time = new \DateTimeImmutable('2026-09-01T00:00:00-07:00');
        $time->decide($entry->id, true, 0, $revision);
        self::assertSame($retained, $time->entryDetails($entry->id)['time_review']);
        self::assertSame($events, $s->sql->rows('sis_history_events'));
        $evidence = $s->primaryPositionLedger()->approvalEvidence($f->employee, new HistoryReadBudget());
        self::assertSame(2, $evidence['designation_version']);
        self::assertSame($f->two->value, $evidence['position_id']);
        self::assertSame($f->two->value, $time->get($entry->id)->positionId->value);
        $s->access->staff = false;
        $s->access->actor = $f->owner;
        $visible = $s->primaryPositions()->get($f->employee);
        self::assertStringNotContainsString('reason', json_encode($visible));
        self::assertStringNotContainsString('rate_minor', json_encode($visible));
        self::assertSame(
            $retained['primary_position'],
            $time->entryDetails($entry->id)['time_review']['primary_position'],
        );
    }

    public function testTheInstitutionCalendarSwitchesAtLocalMidnightAcrossTheDstBoundary(): void
    {
        $f = $this->fixture();
        $f->s->clock->time = new \DateTimeImmutable('2026-10-31T22:00:00', new \DateTimeZone('America/Los_Angeles'));
        $f->confirm($f->review($f->two, '2026-11-01'));
        self::assertSame($f->one->value, $f->s->primaryPositions()->get($f->employee)['selection']['id']);
        $f->s->clock->time = $f->s->clock->time->modify('+2 hours');
        self::assertSame($f->two->value, $f->s->primaryPositions()->get($f->employee)['selection']['id']);
        self::assertSame('2026-11-01', $f->s->primaryPositions()->get($f->employee)['today']);
    }

    public function testKnownEmploymentDatesMustCoverTheProposedDate(): void
    {
        $f = $this->fixture();
        $service = $f->s->employmentDates();
        $args = [$f->employee, \Domain\Shared\ValueObject\EntityId::generate(), 0,
            '2026-08-01', '2026-08-31', false, 'Fictional dated employment period.'];
        $review = $service->review(...$args);
        $service->confirm(...[...$args, $review['position_revision']]);
        $this->expectException(ValidationException::class);
        $f->service()->review(
            $f->employee,
            \Domain\Shared\ValueObject\EntityId::generate(),
            1,
            'scheduled',
            $f->two,
            2,
            '2026-09-01',
            'Fictional outside known employment period.'
        );
    }

    public function testAConcurrentSourceChangeDuringConfirmationRollsBackBothWrites(): void
    {
        $f = $this->fixture();
        $r = $f->review($f->two);
        $tables = ['sis_history_events', 'sis_history_streams', 'sis_history_operations',
            'sis_primary_positions', 'sis_employee_positions', 'sis_audit'];
        $before = array_map($f->s->sql->rows(...), $tables);
        $audit = new class ($f) implements \Domain\Audit\Repository\AuditTrail {
            public function __construct(private PrimarySchedulingFixture $f)
            {
            }
            public function forSubject(\Domain\Shared\ValueObject\EntityId $subject): array
            {
                return [];
            }
            public function record(
                \Domain\Shared\ValueObject\EntityId $actor,
                string $action,
                \Domain\Shared\ValueObject\EntityId $subject
            ): void {
                $this->f->s->positions()->end(
                    $this->f->employee,
                    $this->f->two,
                    1,
                    '2026-08-31',
                    'Fictional concurrent appointment end.'
                );
            }
        };
        try {
            $f->confirm($r, $audit);
            self::fail('A changing appointment was silently adopted.');
        } catch (ConcurrentModificationException) {
            self::assertSame($before, array_map($f->s->sql->rows(...), $tables));
        }
    }

    public function testProjectionRecoveryRetainsThePlanAndTheUnrecordedBase(): void
    {
        $f = $this->fixture(false);
        $f->confirm($f->review($f->two));
        $root = $f->s->primaryPositionLedger()->inspect($f->employee)['root'];
        $f->s->sql->execute('DELETE FROM sis_primary_positions WHERE employee_id = ?', [$f->employee->value]);
        try {
            $f->s->primaryPositions()->get($f->employee);
            self::fail('A missing projection was silently trusted.');
        } catch (\Domain\Shared\EventSourcing\CorruptHistoryException) {
            $repository = new \Infrastructure\Persistence\Repository\SqlPrimaryPositionRepository(
                $f->s->sql,
                $f->s->dropCipher,
            );
            $repository->save($root->designation(), 0);
        }
        $summary = $f->s->primaryPositions()->get($f->employee);
        self::assertSame('unrecorded', $summary['status']);
        self::assertSame($f->two->value, $summary['scheduled']['selection']['id']);
        $this->expectException(\Domain\Shared\EventSourcing\HistoryReadLimitException::class);
        $f->s->primaryPositionLedger()->inspect($f->employee, budget: new HistoryReadBudget(maximumBytes: 1));
    }

    public function testAnAppointmentThatStartsInTheFutureCanBeScheduledFromItsFirstDate(): void
    {
        $f = $this->fixture();
        $source = $f->s->positionLedger()->verified($f->employee, $f->two);
        $future = \Domain\Shared\ValueObject\EntityId::generate();
        $f->s->positions()->assign(
            $f->employee,
            $future,
            new \Domain\Shared\ValueObject\EntityId($source->job['id']),
            0,
            null,
            '2026-09-01',
            null,
            2500,
            1200,
            'Fictional future appointment agreement.'
        );
        $f->confirm($f->review($future));
        self::assertSame('current', $f->s->primaryPositions()->get($f->employee)['scheduled']['status']);
        self::assertSame($f->one->value, $f->s->primaryPositions()->get($f->employee)['selection']['id']);
        $f->s->clock->time = new \DateTimeImmutable('2026-09-01T00:00:00-07:00');
        self::assertSame($future->value, $f->s->primaryPositions()->get($f->employee)['selection']['id']);
    }

    #[DataProvider('corruptPlans')]
    public function testReplayRejectsMalformedPlanOrContext(string $change): void
    {
        $f = $this->fixture();
        $f->confirm($f->review($f->two));
        $stream = new \Domain\Shared\EventSourcing\StreamReference(
            new \Domain\HumanResources\ValueObject\PrimaryPositionId($f->employee->value),
            'employment_primary_position'
        );
        $events = \EventStoreFixture::history($f->s->connection->queryBuilder())->page($stream)->events;
        $original = $events[1];
        $data = $original->event->payload();
        $context = $original->context;
        match ($change) {
            'same_date' => $data['effective_on'] = $data['recorded_on'],
            'starts_later' => $data['selection']['from'] = '2026-10-01',
            'ends_earlier' => $data['selection']['through'] = '2026-08-31',
            'head' => $data['version'] = 3,
            'extra' => $data['unexpected'] = 'Fictional extra field',
            'reason' => $context = new \Domain\Shared\EventSourcing\EventContext(
                $context->actor,
                $context->effectiveAt, $context->correlation, $context->causation, 'Fictional different reason.'
            ),
            'causation' => $context = new \Domain\Shared\EventSourcing\EventContext(
                $context->actor,
                $context->effectiveAt,
                $context->correlation,
                \Domain\Shared\ValueObject\EntityId::generate(),
                $context->reason
            ),
        };
        $event = \Domain\HumanResources\Event\PrimaryPositionScheduleWasRecorded::occur(
            $stream->aggregateId,
            $data,
            ['__aggregate_type' => 'employment_primary_position']
        )->withPlayhead(2);
        $root = \Domain\HumanResources\PrimaryPositionHistory::root($stream->aggregateId);
        $root->accept($events[0]);
        $this->expectException(\Domain\Shared\EventSourcing\CorruptHistoryException::class);
        $root->accept(new \Domain\Shared\EventSourcing\StoredEvent(
            $original->id,
            $event,
            $context,
            $original->recordedAt,
            $original->hash
        ));
    }

    public static function corruptPlans(): iterable
    {
        foreach (['same_date', 'starts_later', 'ends_earlier', 'head', 'extra', 'reason', 'causation'] as $change) {
            yield $change => [$change];
        }
    }
    public function testFrameworkAndDomainPortsReadTheSameProtectedScheduleDecisions(): void
    {
        $f = $this->fixture();
        $f->confirm($f->review($f->two));
        $f->confirm($f->review(null, null, 'cancelled'));
        $stream = new \Domain\Shared\EventSourcing\StreamReference(
            new \Domain\HumanResources\ValueObject\PrimaryPositionId($f->employee->value),
            'employment_primary_position'
        );
        $domain = \EventStoreFixture::history($f->s->connection->queryBuilder())->page($stream)->events;
        $framework = iterator_to_array(\EventStoreFixture::framework($f->s->connection->queryBuilder())
            ->getAggregateHistoryFor($stream->aggregateId));
        self::assertCount(3, $domain);
        self::assertCount(3, $framework);
        foreach ($domain as $index => $stored) {
            self::assertSame($stored->event::class, $framework[$index]::class);
            self::assertSame($stored->event->payload(), $framework[$index]->payload());
        }
        self::assertStringNotContainsString(
            'Fictional verified future primary change.',
            json_encode($f->s->sql->rows('sis_history_events'))
        );
    }
    public function testASeparateCurrentChangeRetainsThePlanAndItsOriginalDecisionVersion(): void
    {
        $f = $this->fixture();
        $f->confirm($f->review($f->two));
        $f->immediate(null);
        $current = $f->s->primaryPositions()->get($f->employee);
        self::assertSame('cleared', $current['status']);
        self::assertSame(3, $current['designation_version']);
        self::assertSame($f->two->value, $current['scheduled']['selection']['id']);
        $events = $f->s->sql->rows('sis_history_events');
        $f->s->clock->time = new \DateTimeImmutable('2026-09-01T00:00:00-07:00');
        $due = $f->s->primaryPositions()->get($f->employee);
        self::assertSame(3, $due['version']);
        self::assertSame(2, $due['designation_version']);
        self::assertSame($f->two->value, $due['selection']['id']);
        self::assertSame($events, $f->s->sql->rows('sis_history_events'));
    }

    public function testScheduleReadBackReturnsTheAcceptedReceiptWithoutRecording(): void
    {
        $f = $this->fixture();
        $r = $f->review($f->two);
        $args = [...$r['args'], $r['review']['review_token']];
        try {
            $f->service()->confirmed(...$args);
            self::fail('An unrecorded schedule must not read back.');
        } catch (\Domain\Shared\Exception\RecordNotFoundException) {
        }
        $saved = $f->confirm($r);
        $events = $f->s->sql->rows('sis_history_events');
        self::assertSame($saved, $f->service()->confirmed(...$args));
        self::assertSame($events, $f->s->sql->rows('sis_history_events'));
    }
}
