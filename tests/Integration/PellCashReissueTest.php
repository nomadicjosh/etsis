<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Finance\ValueObject\AccountId;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\PellCashReissueFixture;

final class PellCashReissueTest extends TestCase
{
    private function fixture(string $method = 'eft', int $restored = 5000): PellCashReissueFixture
    {
        require_once dirname(__DIR__) . '/Support/PellCashReissueFixture.php';
        return new PellCashReissueFixture($method, $restored);
    }

    private function refuses(callable $work, string $type = \InvalidArgumentException::class): void
    {
        try {
            $work();
        } catch (\Throwable $error) {
            self::assertInstanceOf($type, $error);
            return;
        }
        self::fail('An invalid reissue was accepted.');
    }

    private function snapshot(PellCashReissueFixture $f): array
    {
        $s = $f->bank->f->posting->p->f->sap->sap->aid->g->sis;
        $result = [];
        foreach (
            ['sis_history_events', 'sis_history_streams', 'sis_history_operations', 'sis_pell_awards',
            'sis_account_balances', 'sis_account_entries', 'sis_account_entry_heads', 'sis_journals'] as $table
        ) {
            $result[$table] = $s->sql->rows($table);
        }
        return $result;
    }

    public function testActualReissueAtomicallyLinksTheOriginalRestorationAndNewAccountCashWithoutNewAid(): void
    {
        $f = $this->fixture();
        $cash = $f->bank->f;
        $p = $cash->posting;
        $s = $p->p->f->sap->sap->aid->g->sis;
        $events = $s->sql->rows('sis_history_events');
        $original = $p->p->ledger->load($p->award)['definition']['financial_actions'];
        $input = $f->input();
        $review = $cash->review($input);
        $saved = $f->confirm($review, $input);
        self::assertSame($saved, $f->confirm($review, $input));
        $old = $cash->ledger->load($f->bank->payment);
        $new = $cash->ledger->load(new EntityId($saved['id']));
        self::assertSame('reissued', $old['state']['status']);
        self::assertSame(5000, $old['state']['restored_minor']);
        self::assertSame(5000, $old['state']['reissued_minor']);
        self::assertSame('issued', $new['state']['status']);
        self::assertNull($new['state']['received_on']);
        self::assertSame($f->bank->payment->value, $new['state']['payment']['reissue']['payment_id']);
        self::assertSame('5000', $new['state']['payment']['cash_after']['outstanding_minor']);
        self::assertSame('2027-01-20', $new['state']['payment']['cash_after']['lots'][0]['due_on']);
        self::assertSame(-5000, $s->accounts->get(new AccountId($p->account->value))->balance()->minor);
        self::assertSame($original, $p->p->ledger->load($p->award)['definition']['financial_actions']);
        self::assertSame($events, array_slice($s->sql->rows('sis_history_events'), 0, count($events)));
        $check = new \Infrastructure\Projection\SqlAccountProjectionVerifier(
            $s->sql,
            \EventStoreFixture::history($s->connection->queryBuilder())
        );
        self::assertSame('verified', $check->verify(new AccountId($p->account->value))->status);
        self::assertCount(2, $cash->service->show($p->student, 2026)['items']);
    }

    public function testPartialReissuesConsumeOnlyTheirOwnRestoredAllocationsAndKeepOriginalReceipts(): void
    {
        $f = $this->fixture();
        $cash = $f->bank->f;
        $first = $f->input(2000);
        $review = $cash->review($first);
        $saved = $f->confirm($review, $first);
        self::assertSame('restored_pending_resolution', $cash->ledger->load($f->bank->payment)['state']['status']);
        $this->refuses(fn() => $cash->review($f->input(3001, 'FICTIONAL.OVER.ALLOCATION')));
        $second = $f->input(3000, 'FICTIONAL.ACTUAL.REISSUE.02');
        $f->confirm($cash->review($second), $second);
        self::assertSame('reissued', $cash->ledger->load($f->bank->payment)['state']['status']);
        self::assertSame($saved, $f->confirm($review, $first));
        $this->refuses(fn() => $cash->review($f->input(1, 'FICTIONAL.ALREADY.DISPOSED')));
    }

    public function testNewCheckAndEftAttemptsPreserveTheFirstCheckCeilingAndOriginalLotDates(): void
    {
        foreach (['check_mailed', 'eft'] as $method) {
            $f = $this->fixture('check_mailed');
            $cash = $f->bank->f;
            $cash->posting->p->f->sap->sap->aid->g->sis->clock->time = new \DateTimeImmutable('2027-01-07T20:00:00Z');
            $input = $f->input();
            $input['method'] = $method;
            $saved = $f->confirm($cash->review($input), $input);
            $new = $cash->ledger->load(new EntityId($saved['id']));
            self::assertSame('2027-09-03', $new['state']['unclaimed_due_on']);
            self::assertSame('2027-01-06', $new['state']['payment']['cash_before']['lots'][0]['created_on']);
            self::assertSame('2027-01-20', $new['state']['payment']['cash_before']['lots'][0]['due_on']);
            $cash->posting->p->f->sap->sap->aid->g->sis->clock->time = new \DateTimeImmutable('2027-08-31T20:00:00Z');
            $a = ['kind' => 'failed', 'on' => '2027-08-31', 'reference' => 'FICTIONAL.LATER.REISSUE.FAILURE',
                'qualified' => true];
            $id = new EntityId($saved['id']);
            $student = $cash->posting->student;
            $r = $cash->service->reviewOutcome($student, 2026, $id, 1, $a, 'Fictional later reissue failure.');
            $cash->service->confirmOutcome(
                $student,
                2026,
                $id,
                1,
                $a,
                'Fictional later reissue failure.',
                new EntityId($r['operation_id']),
                $r['review_token']
            );
            self::assertSame('2027-09-03', $cash->ledger->load($id)['state']['retry_due_on']);
        }
        $f = $this->fixture();
        $cash = $f->bank->f;
        $cash->posting->p->f->sap->sap->aid->g->sis->clock->time = new \DateTimeImmutable('2027-01-07T20:00:00Z');
        $input = $f->input();
        $input['method'] = 'check_mailed';
        $saved = $f->confirm($cash->review($input), $input);
        self::assertSame('2027-09-04', $cash->ledger->load(new EntityId($saved['id']))['state']['unclaimed_due_on']);
    }

    public function testUnsettledFundsMissingQualificationsForeignLotsAndExpiredAttemptWindowsCannotBeReissued(): void
    {
        $f = $this->fixture(restored: 0);
        $cash = $f->bank->f;
        $before = $this->snapshot($f);
        $this->refuses(fn() => $cash->review($f->input()));
        self::assertSame($before, $this->snapshot($f));
        $f = $this->fixture();
        $cash = $f->bank->f;
        $before = $this->snapshot($f);
        foreach (['qualification', 'lot', 'version', 'ordinary'] as $bad) {
            $input = $f->input();
            if ($bad === 'qualification') {
                $input['reissue']['qualifications']['settlement_qualified'] = false;
            }
            if ($bad === 'lot') {
                $input['allocations'][0]['id'] = EntityId::generate()->value;
            }
            if ($bad === 'version') {
                --$input['reissue']['version'];
            }
            if ($bad === 'ordinary') {
                $input['reissue'] = null;
            }
            $this->refuses(fn() => $cash->review($input), in_array($bad, ['version', 'ordinary'], true)
                ? \Domain\Shared\Exception\ConcurrentModificationException::class : \InvalidArgumentException::class);
            self::assertSame($before, $this->snapshot($f));
        }
        $s = $cash->posting->p->f->sap->sap->aid->g->sis;
        $s->clock->time = new \DateTimeImmutable('2027-02-20T20:00:00Z');
        self::assertSame('2027-02-20', $cash->review($f->input())['proposal']['action']['reissue']['on']);
        $s->clock->time = $s->clock->time->modify('+1 day');
        $this->refuses(fn() => $cash->review($f->input()));
        self::assertSame($before, $this->snapshot($f));
    }

    public function testAFailedChildCanBeRestoredAndReissuedWithoutDeadlockingItsPartiallyResolvedAncestor(): void
    {
        $f = $this->fixture();
        $cash = $f->bank->f;
        $p = $cash->posting;
        $input = $f->input(2000);
        $saved = $f->confirm($cash->review($input), $input);
        $child = new EntityId($saved['id']);
        $cash->posting->p->f->sap->sap->aid->g->sis->clock->time = new \DateTimeImmutable('2027-01-07T20:00:00Z');
        $a = ['kind' => 'failed', 'on' => '2027-01-07', 'reference' => 'FICTIONAL.CHILD.EFT.REJECTED',
            'qualified' => true];
        $r = $cash->service->reviewOutcome($p->student, 2026, $child, 1, $a, 'Fictional child bank rejection.');
        $cash->service->confirmOutcome(
            $p->student,
            2026,
            $child,
            1,
            $a,
            'Fictional child bank rejection.',
            new EntityId($r['operation_id']),
            $r['review_token']
        );
        self::assertSame('2027-02-21', $cash->ledger->load($child)['state']['retry_due_on']);
        $this->refuses(
            fn() => $cash->review($f->input(1000, 'FICTIONAL.BLOCKED.ANCESTOR.REISSUE')),
            \Domain\Shared\Exception\ConcurrentModificationException::class
        );
        $bank = new \Tests\Support\PellCashRestorationFixture($cash, $child, fail: false);
        $incoming = $bank->input(2000, 'FICTIONAL.CHILD.BANK.RESTORATION');
        $incoming['on'] = '2027-01-07';
        $bank->confirm($bank->review($incoming), $incoming, version: 2, position: 6);
        $again = $f->input(2000, 'FICTIONAL.CHILD.ACTUAL.REISSUE', $child);
        $f->confirm($cash->review($again), $again);
        self::assertSame('reissued', $cash->ledger->load($child)['state']['status']);
        self::assertSame('restored_pending_resolution', $cash->ledger->load($f->bank->payment)['state']['status']);
        $last = $f->input(3000, 'FICTIONAL.ANCESTOR.REMAINING.REISSUE');
        $f->confirm($cash->review($last), $last);
        self::assertSame('reissued', $cash->ledger->load($f->bank->payment)['state']['status']);
        self::assertCount(4, $cash->service->show($p->student, 2026)['items']);
    }

    public function testMandatoryAuditFailureRollsBackBothCashRootsTheAwardAndEveryFinancialReceipt(): void
    {
        $f = $this->fixture();
        $cash = $f->bank->f;
        $input = $f->input();
        $review = $cash->review($input);
        $before = $this->snapshot($f);
        $cash->service = $cash->make(new class implements \Domain\Audit\Repository\AuditTrail {
            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                if ($action === 'pell_cash.posted') {
                    throw new \RuntimeException('Fictional final reissue audit failure.');
                }
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
        });
        $this->refuses(fn() => $f->confirm($review, $input), \RuntimeException::class);
        self::assertSame($before, $this->snapshot($f));
        $cash->service = $cash->make();
        self::assertSame(1, $f->confirm($review, $input)['version']);
    }

    public function testAnUnpairedDispositionCannotHideAFailedPaymentOrAuthenticateAReissue(): void
    {
        $f = $this->fixture();
        $cash = $f->bank->f;
        $s = $cash->posting->p->f->sap->sap->aid->g->sis;
        $reference = 'FICTIONAL.UNPAIRED.REISSUE';
        $id = \Domain\Aid\ValueObject\PellCashPaymentRules::id($reference);
        $a = ['kind' => 'link_reissue', 'payment_id' => $id->value, 'event_id' => EntityId::generate()->value,
            'on' => '2027-01-06', 'reference' => $reference, 'amount_minor' => 5000,
            'allocations' => $f->input()['allocations']];
        $s->transactions->run(fn() => $cash->ledger->record(
            $f->bank->payment,
            3,
            $a,
            hash('sha256', 'fictional-basis'),
            hash('sha256', 'fictional-input'),
            $s->financialCommands()->context(
                $s->access->actor,
                EntityId::generate(),
                'Fictional intentionally unpaired disposition.'
            )
        ));
        $this->refuses(
            fn() => $cash->service->show($cash->posting->student, 2026),
            \Domain\Shared\EventSourcing\CorruptHistoryException::class
        );
        $this->refuses(
            fn() => $cash->review($cash->input(reference: 'FICTIONAL.BLOCKED.UNPAIRED.CASH')),
            \Domain\Shared\EventSourcing\CorruptHistoryException::class
        );
    }

    public function testAcceptedReissueReceiptsSurviveExpiryDisabledSettingsAndClosureUnderCurrentDuties(): void
    {
        $f = $this->fixture();
        $cash = $f->bank->f;
        $p = $cash->posting;
        $input = $f->input();
        $review = $cash->review($input);
        $saved = $f->confirm($review, $input);
        $p->p->institution->settings = [];
        $p->p->f->sap->sap->aid->g->sis->clock->time = new \DateTimeImmutable('2028-02-01T20:00:00Z');
        self::assertSame($saved, $f->confirm($review, $input));
        $p->p->f->sap->sap->aid->asOwner();
        $this->refuses(fn() => $f->confirm($review, $input), \Domain\Shared\Exception\AccessDeniedException::class);
        $owner = $cash->service->show($p->student, 2026, 'owner');
        self::assertSame('reissued', $owner['items'][0]['status']);
        self::assertSame(5000, $owner['items'][0]['reissued_minor']);
        self::assertTrue($owner['items'][1]['is_reissue']);
        self::assertStringNotContainsString('FICTIONAL.', json_encode($owner, JSON_THROW_ON_ERROR));
    }

    public function testLinkedReissueFactsWithoutTheirActualAccountAndJournalCannotReleaseMoreMoney(): void
    {
        $f = $this->fixture();
        $cash = $f->bank->f;
        $p = $cash->posting;
        $s = $p->p->f->sap->sap->aid->g->sis;
        $input = $f->input();
        $proposal = $cash->review($input);
        $r = $s->transactions->run(fn() =>
            $cash->service->paymentBasis($p->student, 2026, $f->bank->payment, true));
        $a = $proposal['proposal']['action'];
        $a['cash_input'] = \Domain\Aid\Service\PellCashSources::input(
            $r['account'],
            $input['cash'],
            $r['period'],
            $a['posted_on']
        );
        $op = new EntityId($proposal['operation_id']);
        $q = $proposal['proposal'];
        $id = new EntityId($a['payment_id']);
        $context = new \Domain\Shared\EventSourcing\EventContext(
            $s->access->actor,
            $s->clock->now(),
            $op,
            $op,
            reason: $q['reason']
        );
        $s->transactions->run(function () use ($f, $cash, $p, $a, $id, $q, $r, $op, $context): void {
            $saved = $cash->ledger->record($id, 0, $a, $q['basis_hash'], $q['input_hash'], $context);
            $d = $r['parent']['definition'];
            $d['cash_ids'][] = $id->value;
            $p->p->ledger->record(
                $p->award,
                $d,
                'link_cash',
                $r['parent']['version'],
                $q['basis_hash'],
                $q['input_hash'],
                new \Domain\Shared\EventSourcing\EventContext(
                    $context->actor,
                    $context->effectiveAt,
                    \Domain\Aid\Service\PellCashPaymentLedger::linkOperation($op),
                    causation: new EntityId($saved['event_id']),
                    reason: $q['reason']
                )
            );
            $cash->ledger->record(
                $f->bank->payment,
                3,
                ['kind' => 'link_reissue', 'payment_id' => $id->value,
                'event_id' => $saved['event_id'], 'on' => $a['reissue']['on'], 'reference' => $a['reference'],
                'amount_minor' => $a['amount_minor'], 'allocations' => $a['allocations']],
                $q['basis_hash'],
                $q['input_hash'],
                new \Domain\Shared\EventSourcing\EventContext(
                    $context->actor,
                    $context->effectiveAt,
                    \Domain\Aid\Service\PellCashPaymentLedger::reissueOperation($op),
                    causation: new EntityId($saved['event_id']),
                    reason: $q['reason']
                )
            );
        });
        self::assertCount(2, $cash->ledger->forAward($p->p->ledger->load($p->award)));
        $before = $this->snapshot($f);
        foreach (
            [fn() => $cash->service->show($p->student, 2026),
            fn() => $cash->review($cash->input(reference: 'FICTIONAL.BLOCKED.UNPAIRED.PAYMENT')),
            fn() => $p->review()] as $work
        ) {
            $this->refuses($work, \Domain\Shared\EventSourcing\CorruptHistoryException::class);
            self::assertSame($before, $this->snapshot($f));
        }
    }

    public function testALaterFailureDuringFinalAuditRollsBackTheNewPaymentOriginalDispositionAndOutcomeTogether(): void
    {
        $f = $this->fixture();
        $cash = $f->bank->f;
        $input = $f->input();
        $review = $cash->review($input);
        $before = $this->snapshot($f);
        $cash->service = $cash->make(new class ($cash) implements \Domain\Audit\Repository\AuditTrail {
            public function __construct(private \Tests\Support\PellCashPaymentFixture $cash)
            {
            }
            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                if ($action !== 'pell_cash.posted') {
                    return;
                }
                $service = $this->cash->make();
                $student = $this->cash->posting->student;
                $a = ['kind' => 'failed', 'on' => '2027-01-06', 'reference' => 'FICTIONAL.CONCURRENT.REJECTION',
                    'qualified' => true];
                $r = $service->reviewOutcome($student, 2026, $subject, 1, $a, 'Fictional concurrent bank rejection.');
                $service->confirmOutcome(
                    $student,
                    2026,
                    $subject,
                    1,
                    $a,
                    'Fictional concurrent bank rejection.',
                    new EntityId($r['operation_id']),
                    $r['review_token']
                );
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
        });
        $this->refuses(
            fn() => $f->confirm($review, $input),
            \Domain\Shared\Exception\ConcurrentModificationException::class
        );
        self::assertSame($before, $this->snapshot($f));
    }

    public function testPrivateReissueValidationRedactsPredecessorEvidenceAndReasonsFromExceptionArguments(): void
    {
        $f = $this->fixture();
        $cash = $f->bank->f;
        $previous = ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');
        try {
            foreach (['qualification', 'amount', 'encoding'] as $bad) {
                $input = $f->input(reference: 'FICTIONAL.PRIVATE.REISSUE.ALLOCATION.SENTINEL');
                $input['requirements_reference'] = 'FICTIONAL.PRIVATE.REISSUE.EVIDENCE.SENTINEL';
                $input['cash']['reference'] = 'FICTIONAL.PRIVATE.REISSUE.CASH.SENTINEL';
                if ($bad === 'qualification') {
                    $input['reissue']['qualifications']['settlement_qualified'] = false;
                }
                if ($bad === 'amount') {
                    $input['amount_minor'] = 5001;
                }
                if ($bad === 'encoding') {
                    $input['requirements_reference'] .= "\xFF";
                }
                try {
                    $cash->service->review(
                        $cash->posting->student,
                        2026,
                        3,
                        5,
                        $input,
                        'FICTIONAL.PRIVATE.REISSUE.REASON.SENTINEL'
                    );
                    self::fail('Invalid private reissue succeeded.');
                } catch (\InvalidArgumentException $error) {
                    $trace = json_encode($error->getTrace(), JSON_THROW_ON_ERROR);
                    foreach (['ALLOCATION', 'EVIDENCE', 'CASH', 'REASON'] as $key) {
                        self::assertStringNotContainsString('FICTIONAL.PRIVATE.REISSUE.' . $key . '.SENTINEL', $trace);
                    }
                }
            }
        } finally {
            ini_set('zend.exception_ignore_args', $previous);
        }
    }

    public function testTwoReviewedReissuesCannotSpendTheSameOriginalPositionWithoutFreshReview(): void
    {
        $f = $this->fixture();
        $cash = $f->bank->f;
        $first = $f->input(2000);
        $second = $f->input(3000, 'FICTIONAL.CONCURRENT.REISSUE.02');
        $a = $cash->review($first);
        $b = $cash->review($second);
        $f->confirm($a, $first);
        $before = $this->snapshot($f);
        $this->refuses(
            fn() => $f->confirm($b, $second),
            \Domain\Shared\Exception\ConcurrentModificationException::class
        );
        self::assertSame($before, $this->snapshot($f));
        $second = $f->input(3000, 'FICTIONAL.CONCURRENT.REISSUE.02');
        $f->confirm($cash->review($second), $second);
        self::assertSame(5000, $cash->ledger->load($f->bank->payment)['state']['reissued_minor']);
    }

    public function testAChargeCorrectionCanMakeAnOriginalRestoredAllocationPayableAgainWithoutANewDeadline(): void
    {
        $f = $this->fixture(restored: 0);
        $bank = $f->bank;
        $cash = $bank->f;
        $p = $cash->posting;
        $s = $p->p->f->sap->sap->aid->g->sis;
        $input = $f->input();
        $account = $s->accounts->get(new AccountId($p->account->value));
        $charge = EntityId::generate();
        $account->post(
            $charge,
            \Domain\Finance\Enum\EntryType::Charge,
            new \Domain\Finance\ValueObject\Money(10000, 'USD'),
            $s->access->actor,
            true
        );
        $s->transactions->run(fn() => $s->accounts->save($account, $s->financialCommands()->context(
            $s->access->actor,
            EntityId::generate(),
            'Fictional actual later allowable charge.'
        )));
        $incoming = $bank->input();
        $incoming['cash']['lots'] = [];
        $incoming['reinstated'] = [];
        $bank->confirm($bank->review($incoming), $incoming, position: 5);
        $account = $s->accounts->get(new AccountId($p->account->value));
        $account->creditCharge(
            $charge,
            EntityId::generate(),
            new \Domain\Finance\ValueObject\Money(5000, 'USD'),
            $s->access->actor,
            hash('sha256', 'fictional-actual-charge-credit')
        );
        $s->transactions->run(fn() => $s->accounts->save($account, $s->financialCommands()->context(
            $s->access->actor,
            EntityId::generate(),
            'Fictional actual charge correction.'
        )));
        $context = $cash->service->reissueContext($p->student, 2026, $bank->payment);
        self::assertSame([], $context['lots']);
        self::assertSame(5000, $context['available_lots'][0]['amount_minor']);
        self::assertSame('2027-01-06', $context['available_lots'][0]['created_on']);
        $input['cash'] = $p->input()['cash'];
        $input['cash']['lots'] = [['id' => $context['available_lots'][0]['id'],
            'created_on' => '2027-01-06', 'outstanding_minor' => 5000]];
        $input['reissue']['version'] = $context['predecessor_version'];
        $saved = $f->confirm($cash->review($input), $input);
        $new = $cash->ledger->load(new EntityId($saved['id']))['state']['payment'];
        self::assertSame('2027-01-20', $new['cash_before']['lots'][0]['due_on']);
        self::assertSame('0', $new['cash_after']['outstanding_minor']);
        self::assertSame(0, $s->accounts->get(new AccountId($p->account->value))->balance()->minor);
    }
}
