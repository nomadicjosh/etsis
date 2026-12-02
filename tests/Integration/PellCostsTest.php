<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Access\Enum\GrantKind;
use Domain\Aid\ValueObject\AttendanceCosts;
use Domain\Aid\ValueObject\PellCosts;
use Domain\Aid\ValueObject\PellReview;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\EligibilityFixture;

final class PellCostsTest extends TestCase
{
    private function fixture(): EligibilityFixture
    {
        require_once dirname(__DIR__) . '/Support/EligibilityFixture.php';
        $f = new EligibilityFixture();
        foreach (['sis:aid:costs:read', 'sis:finance:read', 'sis:aid:costs:assign'] as $duty) {
            $this->grant($f, $duty, true);
        }
        return $f;
    }

    private function grant(EligibilityFixture $f, string $duty, bool $enabled): void
    {
        $s = $f->sap->sap->aid->g->sis;
        $permission = $s->sql->one('sis_access_permissions', ['name' => $duty]);
        $f->sap->sap->aid->g->roles->assign(
            GrantKind::UserPermission,
            $s->access->actor,
            new EntityId($permission['id']),
            $enabled
        );
    }

    private function costs(): array
    {
        $costs = array_fill_keys(AttendanceCosts::COMPONENTS, 0);
        $costs['tuition'] = 900000;
        $costs['housing'] = 100000;
        $costs['food'] = 50000;
        return ['calendar' => 'semester', 'year_hours_milli' => 24000, 'period_hours_milli' => 18000,
            'year_weeks' => 30, 'period_weeks' => 20, 'costs' => $costs,
            'reference' => 'FICTIONAL.PRIVATE.COST.QUALIFICATION', 'qualified' => true,
            'scope' => 'ordinary_at_least_half_time', 'method' => 'total_lesser_fraction'];
    }

    private function input(EligibilityFixture $f): array
    {
        $input = $f->input();
        $input['pell_review'] = ['findings' => array_fill_keys(PellReview::CHECKS, [
            'status' => 'satisfied', 'reviewed_on' => '2026-12-21', 'reference' => 'FICTIONAL.PRIVATE.PELL',
        ]), 'leu_milli' => 100000, 'outcome' => 'clear', 'qualified' => true, 'cost_review' => $this->costs(),
            'payment_review' => null, 'term_review' => null, 'scheduled_review' => null];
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
        self::fail('Invalid annual costs were accepted.');
    }

    public function testExactLesserFractionsHandleHoursWeeksTiesAndFractionalCents(): void
    {
        $input = $this->costs();
        $result = PellCosts::calculate($input);
        self::assertSame('hours', $result['limiting_basis']);
        self::assertSame('4', $result['multiplier_numerator']);
        self::assertSame('3', $result['multiplier_denominator']);
        self::assertSame(1400000, $result['annual_display_minor']);
        $input['year_hours_milli'] = 36000;
        self::assertSame('weeks', PellCosts::calculate($input)['limiting_basis']);
        $input['period_hours_milli'] = 24000;
        self::assertSame('both', PellCosts::calculate($input)['limiting_basis']);
        $input = $this->costs();
        $input['costs'] = array_fill_keys(AttendanceCosts::COMPONENTS, 0);
        $input['costs']['food'] = 100001;
        $fraction = PellCosts::calculate($input);
        self::assertSame('400004', $fraction['annual_numerator']);
        self::assertSame('3', $fraction['annual_denominator']);
        self::assertSame(133335, $fraction['annual_display_minor']);
        self::assertSame(12501, PellCosts::credits('12.501'));
        $quarter = $this->costs();
        $quarter['calendar'] = 'quarter';
        $quarter['year_hours_milli'] = 36000;
        $quarter['period_hours_milli'] = 48000;
        $quarter['period_weeks'] = 10;
        self::assertSame(787500, PellCosts::calculate($quarter)['annual_display_minor']);
        $fractionalHours = $this->costs();
        $fractionalHours['period_hours_milli'] = 12501;
        $fractionalHours['period_weeks'] = 10;
        self::assertSame('4167', PellCosts::calculate($fractionalHours)['multiplier_denominator']);
        foreach (['12.0001', '1e2', '-12', '012'] as $bad) {
            $this->reject(fn() => PellCosts::credits($bad));
        }
    }

    public function testUnsupportedScopeDefinitionsCostsAndResultTamperingFailClosed(): void
    {
        $f = $this->fixture();
        foreach (['scope', 'hours', 'quarter', 'weeks', 'period', 'negative', 'bounds', 'food', 'qualified'] as $bad) {
            $input = $this->input($f);
            $c = &$input['pell_review']['cost_review'];
            match ($bad) {
                'scope' => $c['scope'] = 'less_than_half_time',
                'hours' => $c['year_hours_milli'] = 23000,
                'quarter' => $c['calendar'] = 'quarter',
                'weeks' => $c['year_weeks'] = 29,
                'period' => $c['period_weeks'] = 80,
                'negative' => $c['costs']['tuition'] = -1,
                'bounds' => $c['costs']['tuition'] = 100000000,
                'food' => $c['costs']['food'] = 0,
                'qualified' => $c['qualified'] = false,
            };
            unset($c);
            $this->reject(fn() => $f->save(input: $input));
        }
        $id = new EntityId($f->save(input: $this->input($f))['id']);
        $definition = $f->service->show($id)['definition'];
        $definition['pell_review']['cost_review']['result']['annual_display_minor']++;
        $this->reject(fn() => \Domain\Aid\ValueObject\EligibilityRules::validate($definition));
    }

    public function testCorrectionRemovalVoidAndOwnerResultsPreserveFactsAndMoney(): void
    {
        $f = $this->fixture();
        $s = $f->sap->sap->aid->g->sis;
        $money = [$s->sql->rows('sis_student_accounts'), $s->sql->rows('sis_journals')];
        $input = $this->input($f);
        $id = new EntityId($f->save(input: $input)['id']);
        $original = $f->service->show($id)['definition'];
        $events = $s->sql->rows('sis_history_events');
        $input['pell_review']['cost_review']['costs']['tuition'] = 800000;
        $f->save($id, 1, $input);
        self::assertSame($original, $f->service->show($id, version: 1)['definition']);
        self::assertSame($events, array_slice($s->sql->rows('sis_history_events'), 0, count($events)));
        $input['pell_review']['cost_review'] = null;
        $this->reject(fn() => $f->save($id, 2, $input));
        $input['remove_pell_costs'] = true;
        $f->save($id, 2, $input);
        self::assertNull($f->service->show($id)['definition']['pell_review']['cost_review']);
        $f->sap->sap->aid->asOwner();
        $owner = $f->service->show($id, 'owner', 1);
        self::assertSame(['annual_display_minor' => 1400000, 'currency' => 'USD'], $owner['pell_cost']);
        $json = json_encode($owner, JSON_THROW_ON_ERROR);
        foreach (['PRIVATE', 'costs', 'reference', 'year_hours', 'qualified', 'annual_numerator'] as $private) {
            self::assertStringNotContainsString($private, $json);
        }
        $f->sap->sap->aid->asStaff();
        $f->save($id, 3, $this->input($f));
        $f->save($id, 4, ['kind' => 'void', 'owner_message' => 'Mistaken review withdrawn.']);
        self::assertSame(
            $original['pell_review']['cost_review'],
            $f->service->show($id)['definition']['pell_review']['cost_review']
        );
        self::assertSame($money, [$s->sql->rows('sis_student_accounts'), $s->sql->rows('sis_journals')]);
    }

    public function testCostAuthorityIsIndependentForReadsWritesWholeReviewRemovalAndAcceptedRetries(): void
    {
        foreach (['sis:aid:costs:read', 'sis:finance:read', 'sis:aid:costs:assign'] as $duty) {
            $f = $this->fixture();
            $input = $this->input($f);
            $id = new EntityId($f->save(input: $input)['id']);
            $remove = $f->input();
            $remove['remove_pell'] = true;
            $student = $f->sap->sap->aid->student;
            $r = $f->service->review($id, 1, $student, $remove, 'Fictional removal.');
            $confirm = fn() => $f->service->confirm(
                $id,
                1,
                $student,
                $remove,
                'Fictional removal.',
                new EntityId($r['operation_id']),
                $r['review_token']
            );
            $saved = $confirm();
            $this->grant($f, $duty, false);
            $this->reject($confirm, AccessDeniedException::class);
            $this->reject(fn() => $f->save($id, 2, $input), AccessDeniedException::class);
            $historical = $f->service->show($id, version: 1);
            if ($duty !== 'sis:aid:costs:assign') {
                self::assertTrue($historical['cost_restricted']);
                self::assertArrayNotHasKey('cost_review', $historical['definition']['pell_review']);
                self::assertStringNotContainsString(
                    'COST.QUALIFICATION',
                    json_encode($historical, JSON_THROW_ON_ERROR)
                );
            }
            $this->grant($f, $duty, true);
            $s = $f->sap->sap->aid->g->sis;
            $s->clock->time = $s->clock->time->modify('+2 hours');
            self::assertSame($saved, $confirm());
        }
    }

    public function testAlteredAmountsAndChangedSourcesCannotAcceptTheOriginalCostProof(): void
    {
        foreach (['amount', 'source'] as $change) {
            $f = $this->fixture();
            $input = $this->input($f);
            $student = $f->sap->sap->aid->student;
            $r = $f->service->review(null, 0, $student, $input, 'Fictional cost review.');
            if ($change === 'amount') {
                $input['pell_review']['cost_review']['costs']['tuition']++;
            } else {
                $f->decide('reviewed', 'reviewed');
            }
            $s = $f->sap->sap->aid->g->sis;
            $before = $s->sql->rows('sis_history_events');
            $this->reject(fn() => $f->service->confirm(
                new EntityId($r['proposal']['id']),
                0,
                $student,
                $input,
                'Fictional cost review.',
                new EntityId($r['operation_id']),
                $r['review_token']
            ), \Domain\Shared\Exception\ValidationException::class);
            self::assertSame($before, $s->sql->rows('sis_history_events'));
            self::assertSame([], $s->sql->rows('sis_aid_eligibility'));
        }
    }

    public function testFinalCostAuthorityRevocationRollsBackTheProtectedWrite(): void
    {
        $f = $this->fixture();
        $s = $f->sap->sap->aid->g->sis;
        $f->service = $f->make(new class ($s) implements \Domain\Audit\Repository\AuditTrail {
            public function __construct(private \SisFixture $s)
            {
            }

            public function forSubject(EntityId $subject): array
            {
                return [];
            }

            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                if ($action === 'aid_eligibility.recorded') {
                    $permission = $this->s->sql->one('sis_access_permissions', ['name' => 'sis:aid:costs:assign']);
                    $this->s->sql->execute(
                        'DELETE FROM sis_access_user_permissions WHERE user_id = ? AND permission_id = ?',
                        [$actor->value, $permission['id']]
                    );
                }
            }
        });
        $before = $s->sql->rows('sis_history_events');
        $this->reject(fn() => $f->save(input: $this->input($f)), AccessDeniedException::class);
        self::assertSame($before, $s->sql->rows('sis_history_events'));
        self::assertSame([], $s->sql->rows('sis_aid_eligibility'));
    }
}
