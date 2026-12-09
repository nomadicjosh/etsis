<?php

declare(strict_types=1);

namespace Tests\Integration;

use Codefy\Domain\EventSourcing\EventStream;
use Domain\AcademicRecord\AcademicCredit;
use Domain\AcademicRecord\Event\InstitutionalCreditWasReinstated;
use Domain\AcademicRecord\ValueObject\AcademicCreditId;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\EarnedCeuFixture;

final class EnrollmentReinstatementCeuTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/EarnedCeuFixture.php';
    }

    private function review(EarnedCeuFixture $f): array
    {
        return $f->sis->reinstatements()->review(
            $f->student,
            $f->offering->section->id,
            $f->enrollment,
            'Reviewed withdrawal and independent CEU evidence.',
        );
    }

    private function confirm(EarnedCeuFixture $f, array $r, ?AuditTrail $audit = null): array
    {
        return $f->sis->reinstatements($audit)->confirm(
            $f->student,
            $f->offering->section->id,
            $f->enrollment,
            new EntityId($r['operation_id']),
            $r['revision'],
            $r['reason'],
            $r['review_token'],
        );
    }

    private function snapshot(EarnedCeuFixture $f): array
    {
        return array_map($f->sis->sql->rows(...), [
            'sis_history_events', 'sis_history_streams', 'sis_history_operations', 'sis_academic_credits',
            'sis_academic_credit_streams', 'sis_registration_streams', 'sis_registration_decisions',
            'sis_enrollments', 'sis_sections', 'sis_account_entries', 'sis_account_balances', 'sis_audit',
        ]);
    }

    private function events(EarnedCeuFixture $f): array
    {
        return iterator_to_array(\EventStoreFixture::framework($f->sis->connection->queryBuilder())
            ->getAggregateHistoryFor(new AcademicCreditId($f->credit->value)));
    }

    public static function awards(): array
    {
        return [
            [[1250], 3000], [[0], 3000], [[1250, null], 3000],
            [[1250, 750, 0], 3000], [[1250, null, 500], 3000], [[1250], 0],
        ];
    }

    #[DataProvider('awards')]
    public function testReinstatementPreservesActualCeusOriginalHistoryMoneyAndAcceptedReceipts(
        array $awards,
        int $academicMilli,
    ): void {
        $f = new EarnedCeuFixture(complete: false, academicMilli: $academicMilli, withdrawn: true);
        $s = $f->sis;
        $ceuReceipts = [];
        foreach ($awards as $milli) {
            $r = $f->review($milli);
            $ceuReceipts[] = [$r, $f->confirm($r)];
        }
        $view = $f->service->view($f->student, $f->offering->section->id, $f->enrollment);
        $history = $s->sql->rows('sis_history_events');
        $money = $s->financialEvents();
        $r = $this->review($f);
        self::assertTrue($r['can_confirm']);
        $summary = ['decision_count' => count($awards), 'award' => $view['earned_ceus']];
        self::assertSame($summary, $r['ceu_preservation']);
        self::assertArrayNotHasKey('ceu_decision_id', $r['ceu_preservation']);
        $result = $this->confirm($f, $r);
        self::assertSame($f->enrollment->value, $result['enrollment_id']);
        self::assertSame($f->credit->value, $result['academic_credit_id']);
        $current = $f->service->view($f->student, $f->offering->section->id, $f->enrollment);
        self::assertSame($view['earned_ceus'], $current['earned_ceus']);
        self::assertNull($current['completed_on']);
        $credit = $s->sql->one('sis_academic_credits', ['id' => $f->credit->value]);
        self::assertSame('A', $credit['status']);
        self::assertSame($academicMilli, (int) $credit['attempted_milli']);
        self::assertSame(0, (int) $credit['completed_milli']);
        self::assertNull($credit['grade_id']);
        self::assertSame($money, $s->financialEvents());
        foreach ($history as $event) {
            self::assertSame($event, $s->sql->one('sis_history_events', ['id' => $event['id']]));
        }
        $page = $s->academicCredits()->history($f->student, $f->offering->section->id, $f->enrollment);
        self::assertSame($summary, end($page['items'])['ceu_preservation']);
        $events = $this->events($f);
        $last = end($events);
        self::assertInstanceOf(InstitutionalCreditWasReinstated::class, $last);
        self::assertSame(
            $last->payload()['previous_decision_id'],
            $last->payload()['ceu_preservation']['ceu_decision_id'],
        );
        $s->clock->time = $s->clock->time->modify('+21 minutes');
        $beforeRetry = $this->snapshot($f);
        self::assertSame($result, $this->confirm($f, $r));
        foreach ($ceuReceipts as [$review, $receipt]) {
            self::assertSame($receipt, $f->confirm($review));
        }
        self::assertSame($beforeRetry, $this->snapshot($f));
    }

    public function testLaterCeuDecisionInvalidatesAnUnconfirmedReviewAndUsesItsOwnFreshBasis(): void
    {
        $f = new EarnedCeuFixture(complete: false, withdrawn: true);
        $f->confirm($f->review());
        $old = $this->review($f);
        $f->confirm($f->review(500));
        $before = $this->snapshot($f);
        try {
            $this->confirm($f, $old);
            self::fail('A later CEU decision must invalidate an unconfirmed reinstatement.');
        } catch (ConcurrentModificationException) {
            self::assertSame($before, $this->snapshot($f));
        }
        $fresh = $this->review($f);
        self::assertSame(2, $fresh['ceu_preservation']['decision_count']);
        self::assertSame(500, $fresh['ceu_preservation']['award']['earned_milli']);
        $this->confirm($f, $fresh);
    }

    public function testRepeatedWithdrawalStartsItsOwnCeuChainAndOriginalRetryDoesNotReopenIt(): void
    {
        $f = new EarnedCeuFixture(complete: false, withdrawn: true);
        $f->confirm($f->review());
        $first = $this->review($f);
        $receipt = $this->confirm($f, $first);
        $s = $f->sis;
        $s->service->drop($f->student, $f->offering->section->id);
        self::assertArrayNotHasKey('ceu_preservation', $this->review($f));
        self::assertSame($receipt, $this->confirm($f, $first));
        self::assertSame('W', $s->sql->one('sis_academic_credits', ['id' => $f->credit->value])['status']);
        $f->confirm($f->review(500));
        $second = $this->review($f);
        self::assertSame(1, $second['ceu_preservation']['decision_count']);
        $this->confirm($f, $second);
    }

    public function testIndependentCeusCannotMakeALaterAcademicGradeCorrectionEligible(): void
    {
        $f = new EarnedCeuFixture(complete: true, withdrawn: true);
        $f->confirm($f->review());
        $before = $this->snapshot($f);
        try {
            $this->review($f);
            self::fail('CEUs cannot bypass a later academic-grade decision.');
        } catch (ValidationException) {
            self::assertSame($before, $this->snapshot($f));
        }
    }

    public function testAuditFailureRollsBackReinstatementAndPreservesCeuSource(): void
    {
        $f = new EarnedCeuFixture(complete: false, withdrawn: true);
        $f->confirm($f->review());
        $r = $this->review($f);
        $audit = new class implements AuditTrail {
            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                throw new \RuntimeException('Fictional required-audit failure.');
            }

            public function forSubject(EntityId $subject): array
            {
                return [];
            }
        };
        $before = $this->snapshot($f);
        try {
            $this->confirm($f, $r, $audit);
            self::fail('A required audit cannot be omitted.');
        } catch (\RuntimeException $error) {
            self::assertSame('Fictional required-audit failure.', $error->getMessage());
            self::assertSame($before, $this->snapshot($f));
        }
    }

    public function testActualCeuDecisionAfterTheFinalAuditRollsBackTheWholeReinstatement(): void
    {
        $f = new EarnedCeuFixture(complete: false, withdrawn: true);
        $f->confirm($f->review());
        $r = $this->review($f);
        $audit = $this->createMock(AuditTrail::class);
        $audit->expects(self::once())->method('record')->willReturnCallback(
            static function (EntityId $actor, string $action, EntityId $subject) use ($f): void {
                $f->sis->audit->record($actor, $action, $subject);
                $f->confirm($f->review(500));
            },
        );
        $before = $this->snapshot($f);
        try {
            $this->confirm($f, $r, $audit);
            self::fail('A later CEU decision must invalidate final completion.');
        } catch (ConcurrentModificationException) {
            self::assertSame($before, $this->snapshot($f));
        }
    }

    public function testRegisteredQuantityCorrectionsAndIndependentCeusRemainSeparatePreservedFacts(): void
    {
        $f = new EarnedCeuFixture(complete: false, lateDropPolicy: true);
        $s = $f->sis;
        $history = \EventStoreFixture::history($s->connection->queryBuilder());
        $registered = new \Domain\AcademicRecord\Service\RegisteredCreditService(
            $s->academicCredits(),
            $s->enrollmentLedger(),
            new \Infrastructure\Persistence\Repository\SqlAcademicCreditRepository($s->sql),
            $history,
            $history,
            $s->access,
            $s->transactions,
            $s->audit,
            $s->clock,
            new \Domain\Shared\Service\ReviewProof($s->dropCipher, $s->clock),
        );
        $v = $registered->view($f->student, $f->offering->section->id, $f->enrollment);
        $r = $registered->review(
            $f->student,
            $f->offering->section->id,
            $f->enrollment,
            $v['expected_version'],
            $v['expected_position'],
            4500,
            'Verified registration quantity.',
            true,
        );
        $registered->confirm(
            $f->student,
            $f->offering->section->id,
            $f->enrollment,
            new EntityId($r['operation_id']),
            $r['expected_version'],
            $r['expected_position'],
            $r['previous_registered_milli'],
            $r['registered_milli'],
            $r['reason'],
            $r['acknowledged'],
            $r['review_token'],
        );
        $s->clock->time = new \DateTimeImmutable('2026-09-02T12:00:00-07:00');
        $s->service->drop($f->student, $f->offering->section->id);
        $f->withdrawn = true;
        $f->confirm($f->review());
        $review = $this->review($f);
        self::assertSame(4500, $review['registered_credit_restoration']['registered_milli']);
        self::assertSame(3000, $review['attempted_milli']);
        self::assertSame(1250, $review['ceu_preservation']['award']['earned_milli']);
        $this->confirm($f, $review);
        $page = $s->academicCredits()->history($f->student, $f->offering->section->id, $f->enrollment);
        self::assertSame(
            $review['registered_credit_restoration'],
            end($page['items'])['registered_credit_restoration'],
        );
        self::assertSame($review['ceu_preservation'], end($page['items'])['ceu_preservation']);
    }

    public function testReplayRejectsMissingForgedOrTransplantedCeuPreservation(): void
    {
        $f = new EarnedCeuFixture(complete: false, withdrawn: true);
        $f->confirm($f->review());
        $this->confirm($f, $this->review($f));
        $events = $this->events($f);
        $last = array_pop($events);
        $original = $last->payload();
        $variants = [$original, $original, $original, $original];
        unset($variants[0]['ceu_preservation']);
        $variants[1]['ceu_preservation']['decision_count'] = 2;
        $variants[2]['ceu_preservation']['award']['earned_milli'] = 0;
        $variants[3]['ceu_preservation']['withdrawal_decision_id'] = EntityId::generate()->value;
        foreach ($variants as $payload) {
            $tampered = InstitutionalCreditWasReinstated::occur(
                $last->aggregateId(),
                $payload,
                $last->metadata(),
            )->withPlayhead($last->playhead());
            try {
                AcademicCredit::reconstituteFromEventStream(new EventStream(
                    $last->aggregateId(),
                    [...array_values($events), $tampered],
                ));
                self::fail('Unverified CEU preservation was replayed.');
            } catch (CorruptHistoryException) {
                self::assertTrue(true);
            }
        }
    }
}
