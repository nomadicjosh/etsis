<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Access\Enum\GrantKind;
use Domain\Aid\ValueObject\PellInstitutionalCorrection;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\IsirFixture;
use Tests\Support\PellReconciliationFixture;

final class PellInstitutionalCorrectionTest extends TestCase
{
    private function fixture(
        bool $returned = false,
        bool $coordinated = true,
        int $amount = 10000
    ): PellReconciliationFixture {
        require_once dirname(__DIR__) . '/Support/PellReconciliationFixture.php';
        $g = new PellReconciliationFixture();
        $this->source($g);
        $student = $g->f->sap->sap->aid->student;
        if ($coordinated) {
            $list = $g->f->service->yearWorklist($student, 2026);
            $input = ['year' => 2026, 'source_id' => $g->f->source->value, 'anchor_id' => $list['anchor_id'],
                'inventory_hash' => $list['inventory_hash'], 'reference' => 'FICTIONAL.PRIVATE.COMPLETE.YEAR',
                'complete_qualified' => true, 'qualified' => true];
            $r = $g->f->service->reviewYear($student, $input, 'Fictional coordinated zero.');
            $g->f->service->confirmYear(
                $student,
                $input,
                'Fictional coordinated zero.',
                new EntityId($r['operation_id']),
                $r['review_token']
            );
        } else {
            $g->f->save($g->prior, 1, ['kind' => 'recalculate_pell',
                'source_id' => $g->f->source->value, 'qualified' => true]);
        }
        $payment = ['id' => EntityId::generate()->value, 'kind' => 'payment', 'parent_id' => null,
            'occurred_on' => '2026-08-15', 'amount_minor' => $amount,
            'source_reference' => 'FICTIONAL.PRIVATE.PAYMENT.ID',
            'evidence_reference' => 'FICTIONAL.PRIVATE.CASH', 'cod_reference' => 'FICTIONAL.PRIVATE.ACCEPTED.COD',
            'voided' => false, 'void_reason' => null, 'replaces_id' => null];
        $entries = [$payment];
        if ($returned) {
            $entries[] = array_replace($payment, ['id' => EntityId::generate()->value, 'kind' => 'return',
                'parent_id' => $payment['id'], 'occurred_on' => '2026-12-20',
                'source_reference' => 'FICTIONAL.PRIVATE.MATCHED.RETURN']);
        }
        $g->f->save($g->prior, 2, $this->payments($entries));
        return $g;
    }

    public function source(PellReconciliationFixture $g, int $number = 2): void
    {
        $source = IsirFixture::source($number);
        $source['sai'] = 14790;
        $source['pell'] = ['eligible' => '', 'maximum' => '', 'minimum' => '',
            'iasg' => '', 'cfh' => '', 'version' => '1'];
        $g->f->isir->receive($source);
        $g->f->decide('reviewed', 'reviewed');
    }

    private function payments(array $entries, bool $pending = false): array
    {
        return ['kind' => 'reconcile_pell', 'entries' => $entries, 'pending' => $pending,
            'pending_reference' => $pending ? 'FICTIONAL.PRIVATE.PENDING' : null,
            'reference' => 'FICTIONAL.PRIVATE.COMPLETE.PAYMENT.EVIDENCE', 'qualified' => true];
    }

    private function input(bool $completed = false): array
    {
        return ['kind' => 'review_pell_error', 'discovered_on' => '2026-12-19',
            'reference' => 'FICTIONAL.PRIVATE.CONFIRMED.INSTITUTIONAL.ERROR', 'error_qualified' => true,
            'qualified' => true, 'completed' => $completed, 'completed_on' => $completed ? '2026-12-21' : null,
            'completion_reference' => $completed ? 'FICTIONAL.PRIVATE.CONFIRMED.CASH.COD.COMPLETION' : null,
            'completion_qualified' => $completed];
    }

    private function reject(callable $action, string $type = \InvalidArgumentException::class): void
    {
        try {
            $action();
        } catch (\Throwable $error) {
            self::assertInstanceOf($type, $error);
            return;
        }
        self::fail('Unsupported institutional Pell correction succeeded.');
    }

    private function confirm(PellReconciliationFixture $g, array $input, array $review, int $version = 3): array
    {
        return $g->f->service->confirm(
            $g->prior,
            $version,
            $g->f->sap->sap->aid->student,
            $input,
            'Fictional qualified review.',
            new EntityId($review['operation_id']),
            $review['review_token']
        );
    }

    private function entries(PellReconciliationFixture $g): array
    {
        return array_map(static function (array $entry): array {
            unset($entry['voided_on']);
            return $entry;
        }, $g->f->ledger->load($g->prior)['definition']['pell_review']['payment_reconciliation']['entries']);
    }

    public function testQualifiedSchoolResponsibilityPreservesCalculationsPaymentsAndMoneyWithoutStudentDebt(): void
    {
        $g = $this->fixture();
        $s = $g->f->sap->sap->aid->g->sis;
        $before = $g->f->service->show($g->prior)['definition'];
        $events = $s->sql->rows('sis_history_events');
        $money = [$s->sql->rows('sis_student_accounts'), $s->sql->rows('sis_journals')];
        $g->f->save($g->prior, 3, $this->input());
        $view = $g->f->service->show($g->prior);
        $fact = $view['definition']['pell_review']['institutional_correction'];
        self::assertTrue(PellInstitutionalCorrection::sameEvidence($before, $view['definition']));
        self::assertSame('institution', $fact['result']['responsibility']);
        self::assertSame(10000, $fact['result']['overpayment_minor']);
        self::assertSame(10000, $fact['result']['remaining_minor']);
        self::assertFalse($fact['result']['student_title_iv_debt']);
        self::assertFalse($fact['result']['federal_referral']);
        self::assertSame('action_required', $view['summary']['pell_school_status']);
        self::assertSame($events, array_slice($s->sql->rows('sis_history_events'), 0, count($events)));
        self::assertSame($money, [$s->sql->rows('sis_student_accounts'), $s->sql->rows('sis_journals')]);
        self::assertTrue($g->f->service->yearWorklist($g->f->sap->sap->aid->student, 2026)['coordinated_current']);
        self::assertSame($before, $g->f->service->show($g->prior, version: 3)['definition']);
    }

    public function testSchoolLiabilityIncludesAmountsBelowTheStudentSmallOverpaymentThreshold(): void
    {
        $g = $this->fixture(amount: 1);
        $g->f->save($g->prior, 3, $this->input());
        $result = $g->f->service->show($g->prior)['definition']['pell_review']['institutional_correction']['result'];
        self::assertSame(1, $result['overpayment_minor']);
        self::assertSame(1, $result['remaining_minor']);
        self::assertSame('action_required', $result['status']);
        self::assertFalse($result['student_title_iv_debt']);
    }

    public function testCompletionRequiresActualFullReturnsNoPendingWorkAndSeparateCompletionQualification(): void
    {
        $g = $this->fixture();
        $this->reject(fn() => $g->f->save($g->prior, 3, $this->input(true)));
        $entries = $this->entries($g);
        $entries[] = array_replace($entries[0], ['id' => EntityId::generate()->value, 'kind' => 'return',
            'parent_id' => $entries[0]['id'], 'occurred_on' => '2026-12-20',
            'source_reference' => 'FICTIONAL.PRIVATE.COMPLETE.RETURN']);
        $g->f->save($g->prior, 3, $this->payments($entries, true));
        $this->reject(fn() => $g->f->save($g->prior, 4, $this->input(true)));
        $g->f->save($g->prior, 4, $this->payments($entries));
        foreach (
            [['completion_qualified' => false], ['completed_on' => '2026-12-18'],
            ['completed_on' => '2026-12-22'], ['completion_reference' => null]] as $bad
        ) {
            $this->reject(fn() => $g->f->save($g->prior, 5, array_replace($this->input(true), $bad)));
        }
        $g->f->save($g->prior, 5, $this->input(true));
        $view = $g->f->service->show($g->prior);
        self::assertSame('completion_recorded', $view['summary']['pell_school_status']);
        self::assertSame(
            0,
            $view['definition']['pell_review']['institutional_correction']['result']['remaining_minor']
        );
    }

    public function testUnknownResponsibilityUnqualifiedStaleAndUncoordinatedEvidenceNeverBecomeSchoolError(): void
    {
        $g = $this->fixture();
        foreach (
            [['error_qualified' => false], ['qualified' => false], ['discovered_on' => '2026-08-14'],
            ['discovered_on' => '2026-12-22'], ['completion_qualified' => true],
            ['completed_on' => '2026-12-21'], ['responsibility' => 'student'], ['reference' => '']] as $bad
        ) {
            $this->reject(fn() => $g->f->save($g->prior, 3, array_replace($this->input(), $bad)));
        }
        $this->reject(fn() => PellInstitutionalCorrection::catalog(2027));
        $s = $g->f->sap->sap->aid->g->sis;
        $s->clock->time = $s->clock->time->modify('+1 day');
        $this->reject(fn() => $g->f->service->schoolContext($g->prior));
        $g = $this->fixture(coordinated: false);
        $this->reject(fn() => $g->f->save($g->prior, 3, $this->input()));
    }

    public function testNewPaymentEvidenceRecalculationAndWithdrawalPreserveOriginalResponsibilityHistory(): void
    {
        $g = $this->fixture();
        $g->f->save($g->prior, 3, $this->input());
        $g->f->save($g->prior, 4, $this->payments($this->entries($g)));
        self::assertNull($g->f->service->show($g->prior)['definition']['pell_review']['institutional_correction']);
        self::assertSame(
            'action_required',
            $g->f->service->show($g->prior, version: 4)['summary']['pell_school_status']
        );
        $g->f->save($g->prior, 5, $this->input());
        $before = $g->f->service->show($g->prior)['definition'];
        $withdraw = ['kind' => 'withdraw_pell_error', 'qualified' => true];
        $g->f->save($g->prior, 6, $withdraw);
        self::assertTrue(PellInstitutionalCorrection::sameEvidence(
            $before,
            $g->f->service->show($g->prior)['definition']
        ));
        self::assertNull($g->f->service->show($g->prior)['definition']['pell_review']['institutional_correction']);
        $g->f->save($g->prior, 7, $this->input());
        $g->f->save($g->prior, 8, ['kind' => 'recalculate_pell',
            'source_id' => $g->f->source->value, 'qualified' => true]);
        self::assertNull($g->f->service->show($g->prior)['definition']['pell_review']['institutional_correction']);
        self::assertSame(
            'action_required',
            $g->f->service->show($g->prior, version: 8)['summary']['pell_school_status']
        );
    }

    public function testOwnersAndUnprivilegedStaffCannotReadEvidenceOrWriteAndClearingRequiresFinancePosting(): void
    {
        $g = $this->fixture();
        self::assertSame(3, $g->f->service->schoolContext($g->prior)['version']);
        $g->f->save($g->prior, 3, $this->input());
        $s = $g->f->sap->sap->aid->g->sis;
        $g->f->sap->sap->aid->asOwner();
        $owner = $g->f->service->show($g->prior, 'owner');
        self::assertSame('action_required', $owner['summary']['pell_school_status']);
        foreach (
            ['PRIVATE', 'discovered_on', 'remaining_minor', 'responsibility',
            'source_hash', 'institutional_correction'] as $key
        ) {
            self::assertStringNotContainsString($key, json_encode($owner, JSON_THROW_ON_ERROR));
        }
        $this->reject(fn() => $g->f->service->schoolContext($g->prior), AccessDeniedException::class);
        $g->f->sap->sap->aid->asStaff();
        $permission = new EntityId($s->sql->one('sis_access_permissions', ['name' => 'sis:finance:post'])['id']);
        $g->f->sap->sap->aid->g->roles->assign(GrantKind::UserPermission, $s->access->actor, $permission, false);
        self::assertArrayHasKey(
            'institutional_correction',
            $g->f->service->show($g->prior)['definition']['pell_review']
        );
        foreach (
            [$this->input(), ['kind' => 'withdraw_pell_error', 'qualified' => true],
            ['kind' => 'void', 'owner_message' => 'Fictional withdrawal.'], $this->payments($this->entries($g)),
            ['kind' => 'recalculate_pell', 'source_id' => $g->f->source->value, 'qualified' => true]] as $input
        ) {
            $this->reject(fn() => $g->f->save($g->prior, 4, $input), AccessDeniedException::class);
        }
    }

    public function testFinalSourceAuthorityAndMandatoryAuditChangesRollBackEveryNewDecision(): void
    {
        foreach (['source', 'authority', 'audit'] as $failure) {
            $g = $this->fixture();
            $s = $g->f->sap->sap->aid->g->sis;
            $g->f->service = $g->f->make(new class ($g, $this, $failure) implements AuditTrail {
                public function __construct(
                    private PellReconciliationFixture $g,
                    private PellInstitutionalCorrectionTest $test,
                    private string $failure
                ) {
                }
                public function forSubject(EntityId $subject): array
                {
                    return [];
                }
                public function record(EntityId $actor, string $action, EntityId $subject): void
                {
                    if ($action !== 'aid_eligibility.recorded') {
                        return;
                    }
                    if ($this->failure === 'source') {
                        $this->test->source($this->g, 3);
                    } elseif ($this->failure === 'authority') {
                        $s = $this->g->f->sap->sap->aid->g->sis;
                        $p = new EntityId($s->sql->one('sis_access_permissions', ['name' => 'sis:finance:post'])['id']);
                        $this->g->f->sap->sap->aid->g->roles->assign(GrantKind::UserPermission, $actor, $p, false);
                    } else {
                        throw new \RuntimeException('Fictional unavailable mandatory audit.');
                    }
                }
            });
            $events = $s->sql->rows('sis_history_events');
            $type = match ($failure) {
                'source' => ConcurrentModificationException::class,
                'authority' => AccessDeniedException::class,
                default => \RuntimeException::class,
            };
            $this->reject(fn() => $g->f->save($g->prior, 3, $this->input()), $type);
            self::assertSame($events, $s->sql->rows('sis_history_events'));
        }
    }

    public function testOriginalReceiptsSurviveLaterVoidSourceAndExpiryButRequireCurrentFinancialAuthority(): void
    {
        $g = $this->fixture();
        $student = $g->f->sap->sap->aid->student;
        $input = $this->input();
        $r = $g->f->service->review($g->prior, 3, $student, $input, 'Fictional qualified review.');
        $saved = $this->confirm($g, $input, $r);
        $g->f->save($g->prior, 4, ['kind' => 'void', 'owner_message' => 'Fictional withdrawn case.']);
        $this->source($g, 3);
        $s = $g->f->sap->sap->aid->g->sis;
        $s->clock->time = $s->clock->time->modify('+2 days');
        $events = $s->sql->rows('sis_history_events');
        self::assertSame($saved, $this->confirm($g, $input, $r));
        self::assertSame($events, $s->sql->rows('sis_history_events'));
        $p = new EntityId($s->sql->one('sis_access_permissions', ['name' => 'sis:finance:post'])['id']);
        $g->f->sap->sap->aid->g->roles->assign(GrantKind::UserPermission, $s->access->actor, $p, false);
        $this->reject(fn() => $this->confirm($g, $input, $r), AccessDeniedException::class);
    }

    public function testCoordinatedRecalculationAndItsOriginalRetryRequireAuthorityToRemoveASchoolReview(): void
    {
        $g = $this->fixture();
        $g->f->save($g->prior, 3, $this->input());
        $s = $g->f->sap->sap->aid->g->sis;
        $student = $g->f->sap->sap->aid->student;
        $list = $g->f->service->yearWorklist($student, 2026);
        $input = ['year' => 2026, 'source_id' => $g->f->source->value, 'anchor_id' => $list['anchor_id'],
            'inventory_hash' => $list['inventory_hash'], 'reference' => 'FICTIONAL.PRIVATE.NEW.ANNUAL.REVIEW',
            'complete_qualified' => true, 'qualified' => true];
        $p = new EntityId($s->sql->one('sis_access_permissions', ['name' => 'sis:finance:post'])['id']);
        $g->f->sap->sap->aid->g->roles->assign(GrantKind::UserPermission, $s->access->actor, $p, false);
        $this->reject(
            fn() => $g->f->service->reviewYear($student, $input, 'Fictional annual review.'),
            AccessDeniedException::class
        );
        $g->f->sap->sap->aid->g->roles->assign(GrantKind::UserPermission, $s->access->actor, $p, true);
        $r = $g->f->service->reviewYear($student, $input, 'Fictional annual review.');
        $confirm = fn() => $g->f->service->confirmYear(
            $student,
            $input,
            'Fictional annual review.',
            new EntityId($r['operation_id']),
            $r['review_token']
        );
        $confirm();
        self::assertNull($g->f->service->show($g->prior)['definition']['pell_review']['institutional_correction']);
        self::assertSame(
            'action_required',
            $g->f->service->show($g->prior, version: 4)['summary']['pell_school_status']
        );
        $g->f->sap->sap->aid->g->roles->assign(GrantKind::UserPermission, $s->access->actor, $p, false);
        $this->reject($confirm, AccessDeniedException::class);
    }

    public function testHistoricalValidationRejectsForgedAmountsStudentDebtAndChangedPaymentEvidence(): void
    {
        $g = $this->fixture(returned: true);
        $record = $g->f->ledger->load($g->prior);
        $fact = PellInstitutionalCorrection::create(
            array_diff_key($this->input(true), ['kind' => true]),
            $record,
            '2026-12-21'
        );
        $after = PellInstitutionalCorrection::apply($record['definition'], $fact, '2026-12-21');
        $bad = $fact;
        $bad['result']['student_title_iv_debt'] = true;
        $this->reject(fn() => PellInstitutionalCorrection::validate($bad, $after));
        $bad = $fact;
        $bad['result']['remaining_minor'] = 1;
        $this->reject(fn() => PellInstitutionalCorrection::validate($bad, $after));
        $bad = $after;
        $bad['pell_review']['payment_reconciliation']['reference'] = 'FICTIONAL.CHANGED.PAYMENT.EVIDENCE';
        $this->reject(fn() => PellInstitutionalCorrection::transition(
            $record['definition'],
            $bad,
            $record['history'][2]
        ));
    }
}
