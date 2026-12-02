<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Access\Enum\GrantKind;
use Domain\Aid\ValueObject\AttendanceCosts;
use Domain\Aid\ValueObject\PellReview;
use Domain\Aid\ValueObject\PellTermAward;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\EligibilityFixture;

final class PellTermAwardTest extends TestCase
{
    private function fixture(): EligibilityFixture
    {
        require_once dirname(__DIR__) . '/Support/EligibilityFixture.php';
        $f = new EligibilityFixture(pellFlags: ['eligible' => 'Y', 'maximum' => '1', 'minimum' => '',
            'iasg' => '', 'cfh' => '', 'version' => '1']);
        $s = $f->sap->sap->aid->g->sis;
        foreach (['sis:aid:costs:read', 'sis:finance:read', 'sis:aid:costs:assign'] as $duty) {
            $permission = $s->sql->one('sis_access_permissions', ['name' => $duty]);
            $f->sap->sap->aid->g->roles->assign(
                GrantKind::UserPermission,
                $s->access->actor,
                new EntityId($permission['id']),
                true
            );
        }
        return $f;
    }

    private function term(): array
    {
        return ['scope' => 'traditional_formula_one', 'term_role' => 'spring', 'fall_spring_weeks' => 30,
            'full_time_credits_milli' => 12000, 'enrolled_credits_milli' => 9000,
            'evidence_on' => '2026-12-21', 'reference' => 'FICTIONAL.PRIVATE.TERM.REVIEW', 'qualified' => true];
    }

    private function input(EligibilityFixture $f): array
    {
        $input = $f->input();
        $costs = array_fill_keys(AttendanceCosts::COMPONENTS, 0);
        $costs['tuition'] = 900000;
        $costs['food'] = 50000;
        $input['pell_review'] = ['findings' => array_fill_keys(PellReview::CHECKS, [
            'status' => 'satisfied', 'reviewed_on' => '2026-12-21', 'reference' => 'FICTIONAL.PRIVATE.PELL',
        ]), 'leu_milli' => 599999, 'outcome' => 'clear', 'qualified' => true,
            'cost_review' => ['calendar' => 'semester', 'year_hours_milli' => 24000, 'period_hours_milli' => 12000,
                'year_weeks' => 30, 'period_weeks' => 15, 'costs' => $costs,
                'reference' => 'FICTIONAL.PRIVATE.ANNUAL', 'qualified' => true,
                'scope' => 'ordinary_at_least_half_time', 'method' => 'total_lesser_fraction'],
            'scheduled_review' => ['qualified' => true], 'payment_review' => null, 'term_review' => $this->term()];
        return $input;
    }

    private function reject(callable $action, string $type = \InvalidArgumentException::class): void
    {
        try {
            $action();
        } catch (\Throwable $e) {
            self::assertInstanceOf($type, $e);
            return;
        }
        self::fail('An invalid term calculation succeeded.');
    }

    private function calculate(
        array $input,
        string $calendar = 'semester',
        string $numerator = '739500',
        string $denominator = '1'
    ): array {
        return PellTermAward::calculate($input, ['result' => ['scheduled_numerator' => $numerator,
            'scheduled_denominator' => $denominator, 'scheduled_display_minor' => 999999999]], [
            'calendar' => $calendar, 'period_weeks' => $calendar === 'semester' ? 15 : 10,
            'period_hours_milli' => 18000,
            'scope' => 'ordinary_at_least_half_time',
        ]);
    }

    public function testEnrollmentIntensityRoundsBeforeProrationAndIsCappedAtFullTime(): void
    {
        foreach (
            [6000 => [50, 184875], 7000 => [58, 214455], 9000 => [75, 277313],
            11000 => [92, 340170], 12000 => [100, 369750], 18000 => [100, 369750],
            6060 => [51, 188573]] as $credits => [$percent, $amount]
        ) {
            $result = $this->calculate(array_replace($this->term(), ['enrolled_credits_milli' => $credits]));
            self::assertSame($percent, $result['intensity_percent']);
            self::assertSame($amount, $result['term_display_minor']);
        }
        $result = $this->calculate($this->term());
        self::assertSame('554625', $result['annual_numerator']);
        self::assertSame('554625', $result['term_numerator']);
        self::assertSame('2', $result['term_denominator']);
        self::assertSame(554625, $result['annual_display_minor']);
    }

    public function testQuarterAndExactCoaLimitedBasisNeverUseRoundedScheduledOrAnnualDisplays(): void
    {
        $result = $this->calculate(
            array_replace($this->term(), ['enrolled_credits_milli' => 8000]),
            'quarter',
            '1000001',
            '3'
        );
        self::assertSame(67, $result['intensity_percent']);
        self::assertSame(3, $result['term_divisor']);
        self::assertSame('67000067', $result['term_numerator']);
        self::assertSame('900', $result['term_denominator']);
        self::assertSame(74445, $result['term_display_minor']);
        $this->reject(fn() => PellTermAward::catalog(2027));
    }

    public function testUnsupportedCalendarsScopesAndRawLessThanHalfTimeCannotUseThisFormula(): void
    {
        foreach (
            ['scope' => 'subscription', 'term_role' => 'summer', 'fall_spring_weeks' => 29,
            'full_time_credits_milli' => 11999, 'enrolled_credits_milli' => 5999,
            'qualified' => false, 'reference' => '', 'evidence_on' => '2026-02-30'] as $field => $bad
        ) {
            $this->reject(fn() => $this->calculate(array_replace($this->term(), [$field => $bad])));
        }
        $this->reject(fn() => $this->calculate(array_replace($this->term(), ['term_role' => 'winter'])));
        $this->reject(fn() => $this->calculate(array_replace($this->term(), ['fall_spring_weeks' => 43])));
        $this->reject(fn() => $this->calculate(array_replace($this->term(), ['full_time_credits_milli' => 18001])));
        $this->reject(fn() => $this->calculate($this->term(), 'trimester'));
    }

    public function testCorrectionsExplicitRemovalAndPrivateOwnerHistoryPreserveOriginalFactsAndMoney(): void
    {
        $f = $this->fixture();
        $input = $this->input($f);
        $s = $f->sap->sap->aid->g->sis;
        $money = [$s->sql->rows('sis_student_accounts'), $s->sql->rows('sis_journals')];
        $id = new EntityId($f->save(input: $input)['id']);
        $original = $f->service->show($id)['definition'];
        $events = $s->sql->rows('sis_history_events');
        $input['pell_review']['term_review']['enrolled_credits_milli'] = 7000;
        $f->save($id, 1, $input);
        self::assertSame($original, $f->service->show($id, version: 1)['definition']);
        self::assertSame($events, array_slice($s->sql->rows('sis_history_events'), 0, count($events)));
        $input['pell_review']['term_review'] = null;
        $this->reject(fn() => $f->save($id, 2, $input));
        $input['remove_term_calculation'] = true;
        $f->save($id, 2, $input);
        self::assertNull($f->service->show($id)['definition']['pell_review']['term_review']);
        $f->sap->sap->aid->asOwner();
        $owner = $f->service->show($id, 'owner', 1);
        self::assertSame(['annual_display_minor' => 554625, 'term_display_minor' => 277313,
            'currency' => 'USD'], $owner['pell_term']);
        foreach (['PRIVATE', 'enrolled_credits_milli', 'evidence_on', 'term_numerator', 'sai'] as $private) {
            self::assertStringNotContainsString($private, json_encode($owner, JSON_THROW_ON_ERROR));
        }
        self::assertSame($money, [$s->sql->rows('sis_student_accounts'), $s->sql->rows('sis_journals')]);
    }

    public function testRemovingAnUpstreamBasisRequiresIntentAndPreservesDependentHistory(): void
    {
        foreach (['remove_scheduled', 'remove_pell_costs', 'remove_pell'] as $removal) {
            $f = $this->fixture();
            $input = $this->input($f);
            $id = new EntityId($f->save(input: $input)['id']);
            $input['pell_review']['term_review'] = null;
            $input['pell_review']['scheduled_review'] = null;
            if ($removal !== 'remove_scheduled') {
                $input['pell_review']['cost_review'] = null;
            }
            if ($removal === 'remove_pell') {
                $input['pell_review'] = null;
            }
            $this->reject(fn() => $f->save($id, 1, $input));
            $input[$removal] = true;
            $f->save($id, 1, $input);
            self::assertNull($f->service->show($id)['definition']['pell_review']['term_review'] ?? null);
            self::assertNotNull($f->service->show($id, version: 1)['definition']['pell_review']['term_review']);
        }
    }

    public function testFutureEvidenceMissingBasesAndForgedReviewCannotBeAccepted(): void
    {
        $f = $this->fixture();
        foreach (['future', 'scheduled', 'costs', 'result'] as $bad) {
            $input = $this->input($f);
            match ($bad) {
                'future' => $input['pell_review']['term_review']['evidence_on'] = '2026-12-22',
                'scheduled' => $input['pell_review']['scheduled_review'] = null,
                'costs' => $input['pell_review']['cost_review'] = null,
                'result' => $input['pell_review']['term_review']['result'] = ['term_display_minor' => 99999999],
            };
            $this->reject(fn() => $f->save(input: $input));
        }
        $input = $this->input($f);
        $student = $f->sap->sap->aid->student;
        $review = $f->service->review(null, 0, $student, $input, 'Fictional term review.');
        $input['pell_review']['term_review']['enrolled_credits_milli'] = 12000;
        $this->reject(fn() => $f->service->confirm(
            new EntityId($review['proposal']['id']),
            0,
            $student,
            $input,
            'Fictional term review.',
            new EntityId($review['operation_id']),
            $review['review_token']
        ));
        self::assertSame([], $f->sap->sap->aid->g->sis->sql->rows('sis_aid_eligibility'));
    }

    public function testOriginalRetryAfterVoidAndExpiryStillRequiresCurrentFinancialAuthority(): void
    {
        $f = $this->fixture();
        $input = $this->input($f);
        $student = $f->sap->sap->aid->student;
        $review = $f->service->review(null, 0, $student, $input, 'Fictional term review.');
        $id = new EntityId($review['proposal']['id']);
        $confirm = fn() => $f->service->confirm(
            $id,
            0,
            $student,
            $input,
            'Fictional term review.',
            new EntityId($review['operation_id']),
            $review['review_token']
        );
        $saved = $confirm();
        $f->save($id, 1, ['kind' => 'void', 'owner_message' => 'Mistaken calculation.']);
        $s = $f->sap->sap->aid->g->sis;
        $s->clock->time = $s->clock->time->modify('+2 hours');
        self::assertSame($saved, $confirm());
        $permission = $s->sql->one('sis_access_permissions', ['name' => 'sis:finance:read']);
        $f->sap->sap->aid->g->roles->assign(
            GrantKind::UserPermission,
            $s->access->actor,
            new EntityId($permission['id']),
            false
        );
        self::assertArrayNotHasKey('term_review', $f->service->show($id, version: 1)['definition']['pell_review']);
        $this->reject($confirm, AccessDeniedException::class);
    }

    public function testFinalAuditSourceChangeRollsBackTheTermAndOriginalSourceObservation(): void
    {
        $f = $this->fixture();
        $s = $f->sap->sap->aid->g->sis;
        $f->service = $f->make(new class ($f) implements \Domain\Audit\Repository\AuditTrail {
            public function __construct(private EligibilityFixture $fixture)
            {
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                if ($action === 'aid_eligibility.recorded') {
                    $this->fixture->isir->receive(\Tests\Support\IsirFixture::source(2));
                }
            }
        });
        $before = $s->sql->rows('sis_history_events');
        $this->reject(fn() => $f->save(input: $this->input($f)));
        self::assertSame($before, $s->sql->rows('sis_history_events'));
        self::assertSame([], $s->sql->rows('sis_aid_eligibility'));
    }
}
