<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Aid\ValueObject\PellPaidAllocationRules;
use Domain\Aid\ValueObject\PellPaymentLimits;
use Domain\Shared\ValueObject\EntityId;
use Domain\Aid\Service\PellPaidAllocationService;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Finance\ValueObject\LedgerSchema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\PellPaidRevisionFixture;

final class PellPaidAllocationTest extends TestCase
{
    private function snapshot(PellPaidRevisionFixture $f): array
    {
        $s = $f->posting->p->f->sap->sap->aid->g->sis;
        $tables = ['sis_history_events', 'sis_history_streams', 'sis_history_operations', 'sis_pell_awards',
            'sis_account_entries', 'sis_account_entry_heads', 'sis_account_balances', 'sis_journals',
            'sis_aid_eligibility', 'sis_isir_applications', 'sis_isir_person_links',
            'sis_access_user_permissions', 'sis_audit'];
        return array_combine($tables, array_map($s->sql->rows(...), $tables));
    }

    private function refuses(callable $run, string $class = \InvalidArgumentException::class): void
    {
        try {
            $run();

        } catch (\Throwable $error) {
            self::assertInstanceOf($class, $error);
            return;
        }
        self::fail('An unqualified paid allocation succeeded.');
    }

    private function audit(callable $run): AuditTrail
    {
        return new class ($run) implements AuditTrail {
            public function __construct(private mixed $run)
            {
            }
            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                ($this->run)($action);
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
        };
    }

    private static function revoke(PellPaidRevisionFixture $f, string $duty): void
    {
        $a = $f->posting->p->f->sap->sap->aid;
        $s = $a->g->sis;
        $row = $s->sql->one('sis_access_permissions', ['name' => $duty]);
        $a->g->roles->assign(
            \Domain\Access\Enum\GrantKind::UserPermission,
            $s->access->actor,
            new EntityId($row['id']),
            false
        );
    }
    private function recorded(bool $zero = false, bool $maximum = false): array
    {
        require_once dirname(__DIR__) . '/Support/PellPaidRevisionFixture.php';
        $f = new PellPaidRevisionFixture($zero);
        if ($maximum) {
            $f->recalculate(number: 3, maximum: true);
        }
        $c = $f->context();
        $input = $f->input($c);
        $f->confirm($f->review($input, $c['version']), $input, $c['version']);
        $r = $f->posting->p->ledger->load($f->posting->award)['definition']['paid_revision'];
        return [$f, $r];
    }

    private function service(PellPaidRevisionFixture $f, ?AuditTrail $audit = null): PellPaidAllocationService
    {
        $s = $f->posting->p->f->sap->sap->aid->g->sis;
        return new PellPaidAllocationService(
            $f->service,
            $f->posting->p->ledger,
            $s->transactions,
            $audit ?? $s->audit,
            $s->clock,
            new ReviewProof($s->dropCipher, $s->clock)
        );
    }

    private function input(array $r, int $amount = 319750, ?array $context = null): array
    {
        return ['context_id' => $context['context_id'] ?? EntityId::generate()->value,
            'source_token' => $context['source_token'] ?? 'FICTIONAL.UNCONSUMED.SOURCE.PROOF',
            'revision_id' => $r['id'], 'effective_on' => '2027-01-06', 'periods' => [
                ['case_id' => $r['basis']['calculations']['cases'][0]['id'], 'amount_minor' => $amount],
            ], 'external' => ['observed_on' => '2027-01-06', 'annual_scope' => 'other_schools_current_award_year',
                'lifetime_scope' => 'excluding_this_school_current_award_year', 'annual_used_units' => 0,
                'lifetime_used_units' => 0, 'annual_limit_percent' => 100, 'year_round_qualified' => false,
                'rounding' => 'cents', 'reference' => 'FICTIONAL.EXPLICIT.EXTERNAL.USE.OBSERVATION'],
            'reference' => 'FICTIONAL.REVISED.ALLOCATION.DECISION',
            ...array_fill_keys(PellPaidAllocationRules::FLAGS, true)];
    }

    public function testActualRecordedCalculationAndMoneyDetermineTheRevisedAllocation(): void
    {
        [$f, $r] = $this->recorded();
        $result = PellPaidAllocationRules::calculate(
            PellPaidAllocationRules::choice($this->input($r)),
            $r,
            $r['basis'],
            PellPaidAllocationRules::catalog(2026),
            '2027-01-06'
        );
        self::assertSame(319750, $result['approved_minor']);
        self::assertSame(350000, $result['net_minor']);
        self::assertSame(30250, $result['excess_net_minor']);
        self::assertSame(0, $result['approved_above_net_minor']);
        self::assertSame('1', $result['allocation_fraction_numerator']);
        self::assertSame('2', $result['allocation_fraction_denominator']);
        self::assertSame(0, $f->posting->p->service->show($f->posting->student, 2026)['summary']['reserved_minor']);
    }

    public function testActualNoAwardAndExhaustedLifetimeAllowOnlyAnExplicitZeroAllocation(): void
    {
        [, $r] = $this->recorded(true);
        $input = $this->input($r, 0);
        $input['external']['lifetime_used_units'] = PellPaymentLimits::percentage('600');
        $result = PellPaidAllocationRules::calculate(
            PellPaidAllocationRules::choice($input),
            $r,
            $r['basis'],
            PellPaidAllocationRules::catalog(2026),
            '2027-01-06'
        );
        self::assertSame(0, $result['approved_minor']);
        self::assertSame(350000, $result['excess_net_minor']);
        $this->expectException(\InvalidArgumentException::class);
        PellPaidAllocationRules::calculate(
            PellPaidAllocationRules::choice($this->input($r, 1)),
            $r,
            $r['basis'],
            PellPaidAllocationRules::catalog(2026),
            '2027-01-06'
        );
    }

    public function testAnnualLifetimeTermAndObservationScopesIndependentlyConstrainTheWholeAllocation(): void
    {
        [, $r] = $this->recorded();
        foreach (['annual', 'lifetime', 'term', 'scope', 'missing', 'fraction', 'rounding', 'stale'] as $kind) {
            $input = $this->input($r);
            if ($kind === 'annual') {
                $input['external']['annual_used_units'] = PellPaymentLimits::percentage('51');
                $input['external']['lifetime_used_units'] = PellPaymentLimits::percentage('51');
            }
            if ($kind === 'lifetime') {
                $input['external']['lifetime_used_units'] = PellPaymentLimits::percentage('551');
            }
            if ($kind === 'term') {
                $input['periods'][0]['amount_minor'] = 319751;
            }
            if ($kind === 'scope') {
                $input['external']['lifetime_scope'] = 'including_current_local_payments';
            }
            if ($kind === 'missing') {
                $input['periods'] = [];
            }
            if ($kind === 'fraction') {
                $input['periods'][0]['amount_minor'] = 1.5;
            }
            if ($kind === 'rounding') {
                $input['external']['rounding'] = 'whole_dollars';
            }
            if ($kind === 'stale') {
                $input['external']['observed_on'] = '2027-01-05';
            }
            try {
                PellPaidAllocationRules::calculate(
                    PellPaidAllocationRules::choice($input),
                    $r,
                    $r['basis'],
                    PellPaidAllocationRules::catalog(2026),
                    '2027-01-06'
                );
                self::fail('An allocation exceeded its actual source or independent qualified limit.');
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public static function allocations(): array
    {
        return ['decrease' => [false, false, 319750, 30250, 'cents'], 'zero' => [true, false, 0, 350000, 'cents'],
            'below_calculated' => [false, false, 300000, 50000, 'cents'],
            'increase' => [false, true, 369750, 0, 'cents'],
            'whole_dollars' => [false, false, 319800, 30200, 'whole_dollars']];
    }

    #[DataProvider('allocations')]
    public function testActualApprovedAllocationAppendsItsDecisionWithoutChangingOriginalFundsOrReleasingMoney(
        bool $zero,
        bool $maximum,
        int $amount,
        int $excess,
        string $rounding
    ): void {
        [$f, $revision] = $this->recorded($zero, $maximum);
        $p = $f->posting;
        $s = $p->p->f->sap->sap->aid->g->sis;
        $service = $this->service($f);
        $c = $service->context($p->student, 2026);
        $input = $this->input($revision, $amount, $c);
        $input['external']['rounding'] = $rounding;
        $before = $p->p->ledger->load($p->award);
        $tables = ['sis_account_entries', 'sis_journals', 'sis_account_balances'];
        $money = array_map($s->sql->rows(...), $tables);
        $reason = 'Fictional independently approved revised allocation and outstanding clearance.';
        $review = $service->review($p->student, 2026, $c['version'], $input, $reason);
        self::assertArrayNotHasKey('basis', $review['proposal']);
        self::assertArrayNotHasKey('allocation_fraction_numerator', $review['proposal']['preview']);
        $operation = new EntityId($review['operation_id']);
        $saved = $service->confirm(
            $p->student,
            2026,
            $c['version'],
            $input,
            $reason,
            $operation,
            $review['review_token']
        );
        self::assertSame($saved, $service->confirm(
            $p->student,
            2026,
            $c['version'],
            $input,
            $reason,
            $operation,
            $review['review_token']
        ));
        $after = $p->p->ledger->load($p->award);
        self::assertSame($before['definition']['financial_actions'], $after['definition']['financial_actions']);
        self::assertSame($before['definition']['periods'], $after['definition']['periods']);
        self::assertSame($before['definition']['paid_revision'], $after['definition']['paid_revision']);
        self::assertSame($amount, $after['definition']['paid_allocation']['preview']['approved_minor']);
        self::assertSame($excess, $after['definition']['paid_allocation']['preview']['excess_net_minor']);
        self::assertSame($before['history'], array_slice($after['history'], 0, count($before['history'])));
        self::assertSame($money, array_map($s->sql->rows(...), $tables));
        $staff = $p->p->service->show($p->student, 2026);
        self::assertArrayNotHasKey('basis', $staff['definition']['paid_allocation']);
        self::assertArrayNotHasKey('choice', $staff['definition']['paid_allocation']);
        self::assertSame(0, $staff['summary']['reserved_minor']);
        self::assertSame('paid_allocation_pending', $staff['summary']['status']);
        self::assertSame($amount, $staff['summary']['allocation_approved_minor']);
        $f->recalculate(true, 5);
        $s->clock->time = $s->clock->time->modify('+1 day');
        self::assertSame($saved, $service->confirm(
            $p->student,
            2026,
            $c['version'],
            $input,
            $reason,
            $operation,
            $review['review_token']
        ));
    }

    public function testConfirmedAllocationReadsBackItsReceiptWithoutRecordingAnEvent(): void
    {
        [$f, $revision] = $this->recorded();
        $p = $f->posting;
        $s = $p->p->f->sap->sap->aid->g->sis;
        $service = $this->service($f);
        $c = $service->context($p->student, 2026);
        $input = $this->input($revision, 319750, $c);
        $reason = 'Fictional independently approved revised allocation and outstanding clearance.';
        $review = $service->review($p->student, 2026, $c['version'], $input, $reason);
        $args = [$p->student, 2026, $c['version'], $input, $reason,
            new EntityId($review['operation_id']), $review['review_token']];
        try {
            $service->confirmed(...$args);
            self::fail('An unrecorded allocation must not read back.');
        } catch (\Domain\Shared\Exception\RecordNotFoundException) {
        }
        $saved = $service->confirm(...$args);
        $events = $s->sql->rows('sis_history_events');
        self::assertSame($saved, $service->confirmed(...$args));
        self::assertSame($events, $s->sql->rows('sis_history_events'));
    }

    public function testWrongPurposeProofMissingQualificationsAndStaleVersionsCannotApproveAnAllocation(): void
    {
        [$f, $revision] = $this->recorded();
        $p = $f->posting;
        $service = $this->service($f);
        $c = $service->context($p->student, 2026);
        $input = $this->input($revision, context: $c);
        $revisionContext = $f->context();
        $before = $this->snapshot($f);
        foreach (['purpose', 'context', 'qualification', 'amount', 'revision', 'version'] as $kind) {
            $bad = $input;
            if ($kind === 'purpose') {
                $bad['source_token'] = $revisionContext['source_token'];
            }
            if ($kind === 'context') {
                $bad['context_id'] = EntityId::generate()->value;
            }
            if ($kind === 'qualification') {
                $bad['external_inventory_qualified'] = false;
            }
            if ($kind === 'amount') {
                $bad['periods'][0]['amount_minor']++;
            }
            if ($kind === 'revision') {
                $bad['revision_id'] = EntityId::generate()->value;
            }
            $this->refuses(
                fn() => $service->review(
                    $p->student,
                    2026,
                    $kind === 'version' ? $c['version'] - 1 : $c['version'],
                    $bad,
                    'Fictional rejected allocation.'
                ),
                match ($kind) {
                    'purpose', 'context' => ValidationException::class,
                    'version' => ConcurrentModificationException::class,
                    default => \InvalidArgumentException::class,
                }
            );
        }
        self::assertSame($before, $this->snapshot($f));
    }

    public function testIndependentCurrentDutiesApplyBeforePrivateReadsAndAfterEveryRequiredAudit(): void
    {
        [$f, $revision] = $this->recorded();
        $p = $f->posting;
        self::revoke($f, 'sis:person:ssn:read');
        $service = $this->service($f);
        $c = $service->context($p->student, 2026);
        $input = $this->input($revision, context: $c);
        $reason = 'Fictional actual independent allocation duties.';
        $review = $service->review($p->student, 2026, $c['version'], $input, $reason);
        $operation = new EntityId($review['operation_id']);
        foreach (['context', 'review', 'confirm'] as $phase) {
            $before = $this->snapshot($f);
            $racing = $this->service($f, $this->audit(static function (string $action) use ($f, $phase): void {
                if (
                    $action === 'pell_paid_allocation.' . match ($phase) {
                    'context' => 'context_read', 'review' => 'reviewed', 'confirm' => 'recorded',
                    }
                ) { self::revoke($f, 'sis:aid:award');
                }
            }));
            $this->refuses(match ($phase) {
                'context' => fn() => $racing->context($p->student, 2026),
                'review' => fn() => $racing->review($p->student, 2026, $c['version'], $input, $reason),
                'confirm' => fn() => $racing->confirm(
                    $p->student,
                    2026,
                    $c['version'],
                    $input,
                    $reason,
                    $operation,
                    $review['review_token']
                ),
            }, AccessDeniedException::class);
            self::assertSame($before, $this->snapshot($f));
        }
        $service->confirm($p->student, 2026, $c['version'], $input, $reason, $operation, $review['review_token']);
        self::revoke($f, 'sis:finance:post');
        $this->refuses(fn() => $service->context($p->student, 2026), AccessDeniedException::class);
        $this->refuses(fn() => $service->confirm(
            $p->student,
            2026,
            $c['version'],
            $input,
            $reason,
            $operation,
            $review['review_token']
        ), AccessDeniedException::class);
    }

    public function testRequiredAuditFailuresAndChangedCalculationsRollBackEveryCoupledRecord(): void
    {
        [$f, $revision] = $this->recorded();
        $p = $f->posting;
        $service = $this->service($f);
        $c = $service->context($p->student, 2026);
        $input = $this->input($revision, context: $c);
        $reason = 'Fictional allocation final-source verification.';
        $review = $service->review($p->student, 2026, $c['version'], $input, $reason);
        foreach (['audit', 'calculation', 'expiry'] as $mode) {
            $before = $this->snapshot($f);
            $racing = $this->service($f, $this->audit(static function (string $action) use ($f, $mode): void {
                if ($action !== 'pell_paid_allocation.recorded') {
                    return;
                }
                if ($mode === 'audit') {
                    throw new \RuntimeException('FICTIONAL.REQUIRED.AUDIT.FAILURE');
                }
                if ($mode === 'calculation') {
                    $f->recalculate(true, 3);
                }
                if ($mode === 'expiry') {
                    $s = $f->posting->p->f->sap->sap->aid->g->sis;
                    $s->clock->time = $s->clock->time->modify('+21 minutes');
                }
            }));
            $this->refuses(
                fn() => $racing->confirm(
                    $p->student,
                    2026,
                    $c['version'],
                    $input,
                    $reason,
                    new EntityId($review['operation_id']),
                    $review['review_token']
                ),
                $mode === 'audit' ? \RuntimeException::class : ConcurrentModificationException::class
            );
            self::assertSame($before, $this->snapshot($f));
            $p->p->f->sap->sap->aid->g->sis->clock->time = new \DateTimeImmutable('2027-01-06T20:00:00Z');
        }
        self::assertSame($c['version'] + 1, $service->confirm(
            $p->student,
            2026,
            $c['version'],
            $input,
            $reason,
            new EntityId($review['operation_id']),
            $review['review_token']
        )['version']);
    }

    public function testNewActualRevisionClearsTheCurrentAllocationButRetainsItsOriginalDecisionAndReceipt(): void
    {
        [$f, $revision] = $this->recorded();
        $p = $f->posting;
        $service = $this->service($f);
        $c = $service->context($p->student, 2026);
        $input = $this->input($revision, context: $c);
        $reason = 'Fictional earlier revised allocation.';
        $review = $service->review($p->student, 2026, $c['version'], $input, $reason);
        $operation = new EntityId($review['operation_id']);
        $saved = $service->confirm(
            $p->student,
            2026,
            $c['version'],
            $input,
            $reason,
            $operation,
            $review['review_token']
        );
        $before = $p->p->ledger->load($p->award);
        $f->recalculate(true, 3);
        $next = $f->context();
        $revisionInput = $f->input($next);
        $f->confirm($f->review($revisionInput, $next['version']), $revisionInput, $next['version']);
        $after = $p->p->ledger->load($p->award);
        self::assertNull($after['definition']['paid_allocation']);
        self::assertSame($before['history'], array_slice($after['history'], 0, count($before['history'])));
        self::assertSame($saved, $service->confirm(
            $p->student,
            2026,
            $c['version'],
            $input,
            $reason,
            $operation,
            $review['review_token']
        ));
    }

    public function testARealProgramReturnDuringFinalAuditRollsBackTheAllocationAndPairedMoney(): void
    {
        require_once dirname(__DIR__) . '/Support/PellCashProgramReturnFixture.php';
        require_once dirname(__DIR__) . '/Support/PellPaidRevisionFixture.php';
        $returns = new \Tests\Support\PellCashProgramReturnFixture();
        $p = $returns->bank->f->posting;
        $f = new PellPaidRevisionFixture(posted: $p);
        $revisionContext = $f->context();
        $revisionInput = $f->input($revisionContext);
        $f->confirm(
            $f->review($revisionInput, $revisionContext['version']),
            $revisionInput,
            $revisionContext['version']
        );
        $revision = $p->p->ledger->load($p->award)['definition']['paid_revision'];
        $service = $this->service($f);
        $c = $service->context($p->student, 2026);
        $input = $this->input($revision, 10000, $c);
        $reason = 'Fictional allocation and actual program-return race.';
        $review = $service->review($p->student, 2026, $c['version'], $input, $reason);
        $before = $this->snapshot($f);
        $racing = $this->service($f, $this->audit(static function (string $action) use ($returns, $p): void {
            if ($action !== 'pell_paid_allocation.recorded') return;
            $input = $returns->input();
            $returns->confirm($returns->review($input), $input, award: $p->p->ledger->load($p->award)['version']);
        }));
        $this->refuses(fn() => $racing->confirm(
            $p->student,
            2026,
            $c['version'],
            $input,
            $reason,
            new EntityId($review['operation_id']),
            $review['review_token']
        ), ValidationException::class);
        self::assertSame($before, $this->snapshot($f));
        $saved = $service->confirm(
            $p->student,
            2026,
            $c['version'],
            $input,
            $reason,
            new EntityId($review['operation_id']),
            $review['review_token']
        );
        $returnInput = $returns->input();
        $returns->confirm(
            $returns->review($returnInput),
            $returnInput,
            award: $p->p->ledger->load($p->award)['version']
        );
        self::assertSame($saved, $service->confirm(
            $p->student,
            2026,
            $c['version'],
            $input,
            $reason,
            new EntityId($review['operation_id']),
            $review['review_token']
        ));
        self::assertSame(15000, $service->context($p->student, 2026)['preview']['net_minor']);
    }

    public function testOriginalReturnCodReconciliationAfterAllocationDoesNotReleaseNewFunding(): void
    {
        require_once dirname(__DIR__) . '/Support/PellReturnCodFixture.php';
        require_once dirname(__DIR__) . '/Support/PellPaidRevisionFixture.php';
        $returns = new \Tests\Support\PellReturnCodFixture();
        try {
            $p = $returns->reports->posting;
            $f = new PellPaidRevisionFixture(posted: $p);
            $c = $f->context();
            $input = $f->input($c);
            $f->confirm($f->review($input, $c['version']), $input, $c['version']);
            $revision = $p->p->ledger->load($p->award)['definition']['paid_revision'];
            $service = $this->service($f);
            $c = $service->context($p->student, 2026);
            $input = $this->input($revision, 10000, $c);
            $reason = 'Fictional allocation after an actual original return.';
            $review = $service->review($p->student, 2026, $c['version'], $input, $reason);
            $saved = $service->confirm(
                $p->student,
                2026,
                $c['version'],
                $input,
                $reason,
                new EntityId($review['operation_id']),
                $review['review_token']
            );
            $s = $p->p->f->sap->sap->aid->g->sis;
            $tables = ['sis_account_entries', 'sis_journals', 'sis_account_balances'];
            $money = array_map($s->sql->rows(...), $tables);
            $cod = $returns->context();
            $returns->confirm($returns->review(context: $cod), $cod);
            self::assertTrue($returns->context()['current']);
            self::assertSame($money, array_map($s->sql->rows(...), $tables));
            self::assertSame('paid_allocation_pending', $p->p->service->show($p->student, 2026)['summary']['status']);
            $this->refuses(fn() => $p->save(1000), ConcurrentModificationException::class);
            self::assertSame($saved, $service->confirm(
                $p->student,
                2026,
                $c['version'],
                $input,
                $reason,
                new EntityId($review['operation_id']),
                $review['review_token']
            ));
        } finally {
            $returns->reports->exchange->close();
        }
    }

    public function testAnAllocationCannotSubstituteItsGenuineAwardPredecessor(): void
    {
        [$f, $revision] = $this->recorded();
        $p = $f->posting;
        $service = $this->service($f);
        $c = $service->context($p->student, 2026);
        $input = $this->input($revision, context: $c);
        $reason = 'Fictional genuine allocation predecessor.';
        $review = $service->review($p->student, 2026, $c['version'], $input, $reason);
        $service->confirm(
            $p->student,
            2026,
            $c['version'],
            $input,
            $reason,
            new EntityId($review['operation_id']),
            $review['review_token']
        );
        $root = $p->p->ledger->load($p->award);
        $before = $this->snapshot($f);
        foreach (['id', 'version', 'event_id'] as $key) {
            $operation = EntityId::generate();
            $d = $root['definition'];
            $a = &$d['paid_allocation'];
            $a['supersedes_id'] = $a['id'];
            $a['id'] = $operation->value;
            $a['basis']['award'] = \Domain\Aid\Service\PellAwardLedger::position($root);
            $a['basis']['award'][$key] = $key === 'version' ? 1 : EntityId::generate()->value;
            unset($a);
            $s = $p->p->f->sap->sap->aid->g->sis;
            $this->refuses(fn() => $p->p->ledger->record(
                $p->award,
                $d,
                'allocate_paid',
                $root['version'],
                LedgerSchema::hash($d),
                LedgerSchema::hash($d),
                new \Domain\Shared\EventSourcing\EventContext(
                    $s->access->actor,
                    $s->clock->now(),
                    $operation,
                    reason: $reason
                )
            ));
        }
        self::assertSame($before, $this->snapshot($f));
    }

    public function testActualMatchingTermsCarryRoundingFractionsAndChangedOrPartialTermsResetTheChain(): void
    {
        require_once dirname(__DIR__) . '/Support/PellPaidAllocationTermsFixture.php';
        $terms = new \Tests\Support\PellPaidAllocationTermsFixture();
        self::assertSame([319800, 319700], array_values(PellPaidAllocationRules::roundingTargets(
            $terms->sources,
            $terms->choices([319800, 319700]),
            100
        )));
        self::assertSame([319800, 319800], array_values(PellPaidAllocationRules::roundingTargets(
            $terms->sources,
            $terms->choices([319700, 319800]),
            100
        )));
        $this->refuses(fn() => PellPaidAllocationRules::roundingTargets(
            $terms->sources,
            $terms->choices([319800, 319800]),
            100
        ));
        $changed = new \Tests\Support\PellPaidAllocationTermsFixture(9000);
        self::assertSame([239800, 319800], array_values(PellPaidAllocationRules::roundingTargets(
            $changed->sources,
            $changed->choices([239800, 319800]),
            100
        )));
    }
}
