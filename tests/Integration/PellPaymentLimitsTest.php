<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Access\Enum\GrantKind;
use Domain\Aid\ValueObject\AttendanceCosts;
use Domain\Aid\ValueObject\PellReview;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\EligibilityFixture;

final class PellPaymentLimitsTest extends TestCase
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

    private function input(EligibilityFixture $f): array
    {
        $input = $f->input();
        $costs = array_fill_keys(AttendanceCosts::COMPONENTS, 0);
        $costs['tuition'] = 900000;
        $costs['food'] = 50000;
        $input['pell_review'] = ['findings' => array_fill_keys(PellReview::CHECKS, [
            'status' => 'satisfied', 'reviewed_on' => '2026-12-21', 'reference' => 'FICTIONAL.PRIVATE.COD',
        ]), 'leu_milli' => 599999, 'outcome' => 'clear', 'qualified' => true,
            'cost_review' => ['calendar' => 'semester', 'year_hours_milli' => 24000, 'period_hours_milli' => 12000,
                'year_weeks' => 30, 'period_weeks' => 15, 'costs' => $costs,
                'reference' => 'FICTIONAL.PRIVATE.ANNUAL', 'qualified' => true,
                'scope' => 'ordinary_at_least_half_time', 'method' => 'total_lesser_fraction'],
            'scheduled_review' => ['qualified' => true],
            'term_review' => ['scope' => 'traditional_formula_one', 'term_role' => 'spring', 'fall_spring_weeks' => 30,
                'full_time_credits_milli' => 12000, 'enrolled_credits_milli' => 9000,
                'evidence_on' => '2026-12-21', 'reference' => 'FICTIONAL.PRIVATE.TERM', 'qualified' => true],
            'payment_review' => ['prior_reviews' => null, 'scope' => 'settled_constant_formula_one',
                'annual_limit_percent' => 100,
                'annual_used_units' => 0, 'year_round_qualified' => false, 'rounding' => 'cents',
                'previous_periods' => 0, 'previous_paid_minor' => 0, 'current_paid_minor' => 0,
                'reference' => 'FICTIONAL.PRIVATE.PAYMENTS', 'policy_reference' => 'FICTIONAL.PRIVATE.POLICY',
                'qualified' => true]];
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
        self::fail('An invalid payment-limit review succeeded.');
    }

    public function testQualifiedCorrectionsRetainOriginalEncryptedFactsAndPrivateOwnerCeilingsWithoutMoney(): void
    {
        $f = $this->fixture();
        $input = $this->input($f);
        $s = $f->sap->sap->aid->g->sis;
        $money = [$s->sql->rows('sis_student_accounts'), $s->sql->rows('sis_journals')];
        $id = new EntityId($f->save(input: $input)['id']);
        $original = $f->service->show($id)['definition'];
        $events = $s->sql->rows('sis_history_events');
        self::assertSame(7, $original['pell_review']['payment_review']['result']['additional_minor']);
        $input['pell_review']['leu_milli'] = 550000;
        $f->save($id, 1, $input);
        self::assertSame(277313, $f->service->show($id)['definition']['pell_review']['payment_review']
            ['result']['additional_minor']);
        self::assertSame($original, $f->service->show($id, version: 1)['definition']);
        self::assertSame($events, array_slice($s->sql->rows('sis_history_events'), 0, count($events)));
        $f->sap->sap->aid->asOwner();
        $owner = $f->service->show($id, 'owner', 1);
        self::assertSame(['additional_minor' => 7, 'currency' => 'USD'], $owner['pell_payment']);
        foreach (
            ['PRIVATE', 'annual_used_units', 'previous_paid_minor', 'leu_milli', 'maximum_numerator'] as $private
        ) {
            self::assertStringNotContainsString($private, json_encode($owner, JSON_THROW_ON_ERROR));
        }
        self::assertSame($money, [$s->sql->rows('sis_student_accounts'), $s->sql->rows('sis_journals')]);
    }

    public function testExplicitAndUpstreamRemovalRetainTheOriginalDependentReview(): void
    {
        foreach (
            ['remove_payment_review', 'remove_term_calculation', 'remove_scheduled',
            'remove_pell_costs', 'remove_pell'] as $removal
        ) {
            $f = $this->fixture();
            $input = $this->input($f);
            $id = new EntityId($f->save(input: $input)['id']);
            $input['pell_review']['payment_review'] = null;
            if ($removal !== 'remove_payment_review') {
                $input['pell_review']['term_review'] = null;
            }
            if (in_array($removal, ['remove_scheduled', 'remove_pell_costs', 'remove_pell'], true)) {
                $input['pell_review']['scheduled_review'] = null;
            }
            if (in_array($removal, ['remove_pell_costs', 'remove_pell'], true)) {
                $input['pell_review']['cost_review'] = null;
            }
            if ($removal === 'remove_pell') {
                $input['pell_review'] = null;
            }
            $this->reject(fn() => $f->save($id, 1, $input));
            $input[$removal] = true;
            $f->save($id, 1, $input);
            self::assertNull($f->service->show($id)['definition']['pell_review']['payment_review'] ?? null);
            self::assertNotNull($f->service->show($id, version: 1)['definition']['pell_review']['payment_review']);
        }
    }

    public function testSameDayUsageMissingTermAndForgedResultCannotBeAccepted(): void
    {
        $f = $this->fixture();
        foreach (['older_cod', 'missing_term', 'forged_result', 'unqualified'] as $bad) {
            $input = $this->input($f);
            match ($bad) {
                'older_cod' => $input['pell_review']['findings']['pell_lifetime']['reviewed_on'] = '2026-12-20',
                'missing_term' => $input['pell_review']['term_review'] = null,
                'forged_result' => $input['pell_review']['payment_review']['result'] = ['additional_minor' => 999999],
                'unqualified' => $input['pell_review']['payment_review']['qualified'] = false,
            };
            $this->reject(fn() => $f->save(input: $input));
        }
        self::assertSame([], $f->sap->sap->aid->g->sis->sql->rows('sis_aid_eligibility'));
        $id = new EntityId($f->save(input: $this->input($f))['id']);
        $saved = $f->service->show($id);
        self::assertTrue($saved['sources_current']);
        $s = $f->sap->sap->aid->g->sis;
        $s->clock->time = $s->clock->time->modify('+1 day');
        $later = $f->service->show($id);
        self::assertFalse($later['sources_current']);
        self::assertSame($saved['definition'], $later['definition']);
    }

    public function testChangedUsageCannotReuseAnEarlierReviewProof(): void
    {
        $f = $this->fixture();
        $input = $this->input($f);
        $student = $f->sap->sap->aid->student;
        $review = $f->service->review(null, 0, $student, $input, 'Fictional payment-limit review.');
        $input['pell_review']['payment_review']['annual_used_units'] = 999999999;
        $this->reject(fn() => $f->service->confirm(
            new EntityId($review['proposal']['id']),
            0,
            $student,
            $input,
            'Fictional payment-limit review.',
            new EntityId($review['operation_id']),
            $review['review_token']
        ));
        self::assertSame([], $f->sap->sap->aid->g->sis->sql->rows('sis_aid_eligibility'));
    }

    public function testAcceptedRemovalRetryAfterExpiryStillRequiresItsOriginalFinancialAuthority(): void
    {
        $f = $this->fixture();
        $input = $this->input($f);
        $student = $f->sap->sap->aid->student;
        $id = new EntityId($f->save(input: $input)['id']);
        $input['pell_review'] = null;
        $input['remove_pell'] = true;
        $review = $f->service->review($id, 1, $student, $input, 'Fictional dependent review removal.');
        $confirm = fn() => $f->service->confirm(
            $id,
            1,
            $student,
            $input,
            'Fictional dependent review removal.',
            new EntityId($review['operation_id']),
            $review['review_token']
        );
        $saved = $confirm();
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
        $this->reject($confirm, AccessDeniedException::class);
        self::assertArrayNotHasKey('payment_review', $f->service->show($id, version: 1)['definition']['pell_review']);
    }

    public function testVoidAndAcceptedRetryPreserveTheOriginalDatedCalculation(): void
    {
        $f = $this->fixture();
        $input = $this->input($f);
        $student = $f->sap->sap->aid->student;
        $review = $f->service->review(null, 0, $student, $input, 'Fictional payment-limit review.');
        $id = new EntityId($review['proposal']['id']);
        $confirm = fn() => $f->service->confirm(
            $id,
            0,
            $student,
            $input,
            'Fictional payment-limit review.',
            new EntityId($review['operation_id']),
            $review['review_token']
        );
        $saved = $confirm();
        $f->save($id, 1, ['kind' => 'void', 'owner_message' => 'Mistaken usage snapshot withdrawn.']);
        $s = $f->sap->sap->aid->g->sis;
        $s->clock->time = $s->clock->time->modify('+2 hours');
        self::assertSame($saved, $confirm());
        self::assertSame(
            7,
            $f->service->show($id)['definition']['pell_review']['payment_review']['result']['additional_minor']
        );
        self::assertTrue($f->service->show($id)['definition']['voided']);
    }

    public function testFinalAuditSourceChangeRollsBackTheLimitReviewAndObservation(): void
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

    public function testFinalFinancialDutyRevocationRollsBackTheEntireCalculation(): void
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
                    $g = $this->fixture->sap->sap->aid->g;
                    $permission = $g->sis->sql->one('sis_access_permissions', ['name' => 'sis:aid:costs:assign']);
                    $g->roles->assign(GrantKind::UserPermission, $actor, new EntityId($permission['id']), false);
                }
            }
        });
        $before = $s->sql->rows('sis_history_events');
        $this->reject(fn() => $f->save(input: $this->input($f)), AccessDeniedException::class);
        self::assertSame($before, $s->sql->rows('sis_history_events'));
        self::assertSame([], $s->sql->rows('sis_aid_eligibility'));
    }
}
