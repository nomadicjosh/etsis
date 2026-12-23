<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Finance\ValueObject\AccountId;
use Domain\Shared\Exception\RecordNotFoundException;
use PHPUnit\Framework\TestCase;
use Tests\Support\PellCashRestorationFixture;

final class PellCashRestorationTest extends TestCase
{
    private function refuses(callable $work, string $type = \InvalidArgumentException::class): void
    {
        try {
            $work();

        } catch (\Throwable $error) {
            self::assertInstanceOf($type, $error);
            return;
        }
        self::fail('An invalid bank restoration succeeded.');
    }

    private function snapshot(PellCashRestorationFixture $f): array
    {
        $s = $f->f->posting->p->f->sap->sap->aid->g->sis;
        $result = [];
        foreach (
            ['sis_history_events', 'sis_history_streams', 'sis_history_operations', 'sis_pell_awards',
            'sis_account_balances', 'sis_account_entries', 'sis_account_entry_heads', 'sis_journals'] as $table
        ) {
            $result[$table] = $s->sql->rows($table);
        }
        return $result;
    }
    private function fixture(): PellCashRestorationFixture
    {
        require_once dirname(__DIR__) . '/Support/PellCashRestorationFixture.php';
        return new PellCashRestorationFixture();
    }

    public function testActualRestorationPreservesOriginalCashAndAtomicallyCompensatesTheAccountAndAsset(): void
    {
        $f = $this->fixture();
        $p = $f->f->posting;
        $s = $p->p->f->sap->sap->aid->g->sis;
        $original = $s->sql->rows('sis_history_events');
        $award = $p->p->ledger->load($p->award);
        $input = $f->input();
        $review = $f->review($input);
        try {
            $f->confirmed($review, $input);
            self::fail('A read-back must not exist before the write.');
        } catch (RecordNotFoundException) {
        }
        $saved = $f->confirm($review, $input);
        self::assertSame($saved, $f->confirmed($review, $input));
        self::assertSame($saved, $f->confirm($review, $input));
        $cash = $f->f->ledger->load($f->payment);
        $a = $cash['state']['restorations'][0];
        self::assertSame('restored_pending_resolution', $cash['state']['status']);
        self::assertSame(5000, $cash['state']['restored_minor']);
        self::assertSame('10000', $a['cash_after']['outstanding_minor']);
        self::assertSame('2027-01-20', $a['cash_after']['lots'][0]['due_on']);
        $account = $s->accounts->get(new AccountId($p->account->value));
        self::assertSame(-10000, $account->balance()->minor);
        self::assertSame(5000, $account->entries()[2]['returned_minor']);
        self::assertSame($original, array_slice($s->sql->rows('sis_history_events'), 0, count($original)));
        self::assertSame($award, $p->p->ledger->load($p->award));
        $receipt = \Domain\Aid\ValueObject\PellCashReceipt::fromAction(
            $cash['state']['payment'],
            $a,
            $saved['event_id']
        );
        self::assertSame((string) $receipt->journalId(), $s->ledgerControl()->records->sourceJournal(
            $p->account->value,
            $receipt->operation()->value
        ));
        $journal = $s->journalRepository()->get($receipt->journalId());
        $lines = [];
        foreach ($journal->lines() as $line) {
            $lines[$line->accountId->value] = $line->amount->minor;
        }
        self::assertSame(5000, $lines[$f->f->asset->value]);
        self::assertSame(0, array_sum($lines));
        $verifier = new \Infrastructure\Projection\SqlAccountProjectionVerifier(
            $s->sql,
            \EventStoreFixture::history($s->connection->queryBuilder())
        );
        self::assertSame('verified', $verifier->verify(new AccountId($p->account->value))->status);
    }

    public function testPartialRestorationsKeepExactRemainingAllocationsAndNeverBecomeNewGrantCredits(): void
    {
        $f = $this->fixture();
        $p = $f->f->posting;
        $s = $p->p->f->sap->sap->aid->g->sis;
        $input = $f->input(2000);
        $firstReview = $f->review($input);
        $first = $f->confirm($firstReview, $input);
        $context = $f->service->context($p->student, 2026, $f->payment);
        self::assertSame(2000, $context['restored_minor']);
        self::assertSame(3000, $context['original_allocations'][0]['amount_minor']);
        self::assertSame(7000, $context['lots'][0]['outstanding_minor']);
        $last = $f->input(3000, 'FICTIONAL.BANK.RESTORATION.ALLOCATION.02');
        $saved = $f->confirm($f->review($last), $last, version: 3, position: 5);
        self::assertSame(4, $saved['version']);
        self::assertSame($first, $f->confirm($firstReview, $input));
        $account = $s->accounts->get(new AccountId($p->account->value));
        $basis = $s->transactions->run(fn() => $f->f->service->paymentBasis($p->student, 2026, $f->payment, true));
        $cash = \Domain\Aid\Service\PellCashSources::input(
            $account,
            $p->input()['cash'],
            $basis['period'],
            '2027-01-06'
        );
        $position = \Domain\Aid\ValueObject\PellCashRules::position(
            $cash,
            \Domain\Aid\ValueObject\PellCashRules::catalog(2026)
        );
        self::assertSame('20000', $position['title_iv_net_minor']);
        self::assertSame('10000', $position['outstanding_minor']);
        self::assertCount(1, $cash['credits']);
        self::assertSame(5000, $cash['cash_payments'][0]['returned_minor']);
        $this->refuses(
            fn() => $f->f->review($f->f->input(reference: 'FICTIONAL.PREMATURE.NEW.CASH')),
            \Domain\Shared\Exception\ConcurrentModificationException::class
        );
    }

    public function testChangedCurrentAllowableChargesDoNotPreventRecordingActualRestoredBankFunds(): void
    {
        $f = $this->fixture();
        $p = $f->f->posting;
        $s = $p->p->f->sap->sap->aid->g->sis;
        $account = $s->accounts->get(new AccountId($p->account->value));
        $account->post(
            \Domain\Shared\ValueObject\EntityId::generate(),
            \Domain\Finance\Enum\EntryType::Charge,
            new \Domain\Finance\ValueObject\Money(10000, 'USD'),
            $s->access->actor,
            true
        );
        $s->transactions->run(fn() => $s->accounts->save($account, $s->financialCommands()->context(
            $s->access->actor,
            \Domain\Shared\ValueObject\EntityId::generate(),
            'Fictional later actual allowable charge.'
        )));
        $input = $f->input();
        $input['cash']['lots'] = [];
        $input['reinstated'] = [];
        $saved = $f->confirm($f->review($input), $input, position: 5);
        $a = $f->f->ledger->load($f->payment)['state']['restorations'][0];
        self::assertSame('0', $a['cash_after']['outstanding_minor']);
        self::assertSame([], $a['cash_after']['lots']);
        self::assertSame(0, $s->accounts->get(new AccountId($p->account->value))->balance()->minor);
        self::assertSame(3, $saved['version']);
    }

    public function testLateKnowledgeRetainsActualBankDateAndCurrentAccountingDateSeparately(): void
    {
        $f = $this->fixture();
        $s = $f->f->posting->p->f->sap->sap->aid->g->sis;
        $s->clock->time = new \DateTimeImmutable('2027-01-09T20:00:00Z');
        $input = $f->input();
        $saved = $f->confirm($f->review($input), $input);
        $a = $f->f->ledger->load($f->payment)['state']['restorations'][0];
        self::assertSame('2027-01-06', $a['on']);
        self::assertSame('2027-01-09', $a['posted_on']);
        $receipt = \Domain\Aid\ValueObject\PellCashReceipt::fromAction(
            $f->f->ledger->load($f->payment)['state']['payment'],
            $a,
            $saved['event_id']
        );
        self::assertSame('2027-01-09', $s->journalRepository()->get($receipt->journalId())->postedOn());
        self::assertSame('2027-01-20', $a['cash_after']['lots'][0]['due_on']);
    }

    public function testKnownBankAllocationsCannotBeDuplicatedAndOriginalAmountsOrLotsCannotBeInflated(): void
    {
        $f = $this->fixture();
        $before = $this->snapshot($f);
        foreach (['amount', 'allocation', 'reinstated', 'future', 'qualification'] as $bad) {
            $input = $f->input();
            if ($bad === 'amount') {
                $input['amount_minor'] = 5001;
            }
            if ($bad === 'allocation') {
                $input['allocations'][0]['amount_minor'] = 5001;
            }
            if ($bad === 'reinstated') {
                $input['reinstated'][0]['id'] = \Domain\Shared\ValueObject\EntityId::generate()->value;
            }
            if ($bad === 'future') {
                $input['on'] = '2027-01-07';
            }
            if ($bad === 'qualification') {
                $input['qualifications']['bank_settled_qualified'] = false;
            }
            $this->refuses(fn() => $f->review($input));
            self::assertSame($before, $this->snapshot($f));
        }
        $input = $f->input(2000);
        $f->confirm($f->review($input), $input);
        $this->refuses(fn() => $f->review($input), \Domain\Shared\Exception\ConcurrentModificationException::class);
        $input['reference'] = ' fictional.bank.restoration.allocation.01 ';
        $this->refuses(fn() => $f->review($input), \Domain\Shared\Exception\ConcurrentModificationException::class);
    }

    public function testFinancialRestorationCannotUseTheNonfinancialOutcomeEndpoint(): void
    {
        $f = $this->fixture();
        $review = $f->review();
        $before = $this->snapshot($f);
        $action = $review['proposal']['action'];
        $p = $f->f->posting;
        $s = $p->p->f->sap->sap->aid->g->sis;
        $basis = $s->transactions->run(fn() => $f->f->service->paymentBasis($p->student, 2026, $f->payment, true));
        $action['cash_input'] = \Domain\Aid\Service\PellCashSources::input(
            $basis['account'],
            $f->input()['cash'],
            $basis['period'],
            '2027-01-06'
        );
        self::assertSame('restored_pending_resolution', \Domain\Aid\ValueObject\PellCashRestorationRules::apply(
            $basis['cash']['state'],
            $action
        )['status']);
        $this->refuses(fn() => $f->f->service->reviewOutcome(
            $f->f->posting->student,
            2026,
            $f->payment,
            2,
            $action,
            'Fictional blocked nonfinancial-route bypass.'
        ));
        self::assertSame($before, $this->snapshot($f));
    }

    public function testAnActualBankAllocationCannotRestoreTwoDifferentFailedPayments(): void
    {
        require_once dirname(__DIR__) . '/Support/PellCashPaymentFixture.php';
        $cash = new \Tests\Support\PellCashPaymentFixture();
        $firstInput = $cash->input(3000);
        $first = $cash->confirm($cash->review($firstInput), $firstInput);
        $secondInput = $cash->input(2000, 'FICTIONAL.RECIPIENT.CASH.02');
        $second = $cash->confirm($cash->review($secondInput), $secondInput, version: 3, position: 4);
        require_once dirname(__DIR__) . '/Support/PellCashRestorationFixture.php';
        $f = new PellCashRestorationFixture($cash, new \Domain\Shared\ValueObject\EntityId($first['id']));
        $g = new PellCashRestorationFixture($cash, new \Domain\Shared\ValueObject\EntityId($second['id']));
        $input = $f->input(3000, 'FICTIONAL.SHARED.BANK.ALLOCATION');
        $saved = $f->confirm($f->review($input), $input, position: 5);
        $before = $this->snapshot($g);
        $this->refuses(
            fn() => $g->review($g->input(2000, 'FICTIONAL.SHARED.BANK.ALLOCATION')),
            \Domain\Shared\Exception\ConcurrentModificationException::class
        );
        self::assertSame($before, $this->snapshot($g));
        $state = $cash->ledger->load($f->payment)['state'];
        $receipt = \Domain\Aid\ValueObject\PellCashReceipt::fromAction(
            $state['payment'],
            $state['restorations'][0],
            $saved['event_id']
        );
        $other = new \Domain\Aid\ValueObject\PellCashReceipt(array_replace($receipt->facts, [
            'payment_id' => \Domain\Shared\ValueObject\EntityId::generate()->value,
            'account_id' => \Domain\Shared\ValueObject\EntityId::generate()->value]));
        self::assertSame((string) $receipt->journalId(), (string) $other->journalId());
    }

    public function testFinalDutyDateAssetAndRoutingChangesRollBackEveryRestorationFact(): void
    {
        foreach (['duty', 'date', 'asset', 'routing'] as $mode) {
            $f = $this->fixture();
            $p = $f->f->posting;
            $s = $p->p->f->sap->sap->aid->g->sis;
            $input = $f->input();
            $review = $f->review($input);
            $f->service = $f->make(new class ($f, $mode) implements \Domain\Audit\Repository\AuditTrail {
                public function __construct(private PellCashRestorationFixture $f, private string $mode)
                {
                }
                public function record(
                    \Domain\Shared\ValueObject\EntityId $actor,
                    string $action,
                    \Domain\Shared\ValueObject\EntityId $subject
                ): void {
                    if ($action !== 'pell_cash.restored') {
                        return;
                    }
                    $a = $this->f->f->posting->p->f->sap->sap->aid;
                    $s = $a->g->sis;
                    if ($this->mode === 'duty') {
                        $permission = $s->sql->one('sis_access_permissions', ['name' => 'sis:finance:ledger']);
                        $a->g->roles->assign(
                            \Domain\Access\Enum\GrantKind::UserPermission,
                            $actor,
                            new \Domain\Shared\ValueObject\EntityId($permission['id']),
                            false
                        );
                    } elseif ($this->mode === 'date') {
                        $s->clock->time = $s->clock->time->modify('+1 day');
                    } elseif ($this->mode === 'asset') {
                        $s->sql->update(
                            'sis_ledger_accounts',
                            ['title' => 'Fictional changed incoming asset'],
                            ['id' => $this->f->f->asset->value]
                        );
                    } else {
                        $s->sql->update(
                            'sis_student_accounts',
                            ['currency' => 'CAD'],
                            ['id' => $this->f->f->posting->account->value]
                        );
                    }
                }
                public function forSubject(\Domain\Shared\ValueObject\EntityId $subject): array
                {
                    return [];
                }
            });
            $snapshot = fn(): array => [$this->snapshot($f), $s->sql->rows('sis_access_user_permissions'),
                $s->sql->rows('sis_ledger_accounts'), $s->sql->rows('sis_student_accounts')];
            $before = $snapshot();
            $this->refuses(fn() => $f->confirm($review, $input), match ($mode) {
                'duty' => \Domain\Shared\Exception\AccessDeniedException::class,
                'routing' => \Domain\Shared\EventSourcing\CorruptHistoryException::class,
                default => \Domain\Shared\Exception\ConcurrentModificationException::class,
            });
            self::assertSame($before, $snapshot());
        }
    }

    public function testPrivateRestorationValidationDoesNotExposeEvidenceInExceptionArguments(): void
    {
        $f = $this->fixture();
        $previous = ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');
        try {
            foreach (['qualification', 'amount', 'encoding'] as $bad) {
                $input = $f->input(reference: 'FICTIONAL.PRIVATE.BANK.ALLOCATION.SENTINEL');
                $input['cash']['reference'] = 'FICTIONAL.PRIVATE.BANK.POSITION.SENTINEL';
                $input['requirements_reference'] = 'FICTIONAL.PRIVATE.BANK.EVIDENCE.SENTINEL';
                if ($bad === 'qualification') {
                    $input['qualifications']['bank_settled_qualified'] = false;
                }
                if ($bad === 'amount') {
                    $input['amount_minor'] = 5001;
                }
                if ($bad === 'encoding') {
                    $input['requirements_reference'] .= "\xFF";
                }
                try {
                    $f->service->review(
                        $f->f->posting->student,
                        2026,
                        $f->payment,
                        2,
                        4,
                        $input,
                        'FICTIONAL.PRIVATE.BANK.REASON.SENTINEL'
                    );
                    self::fail('An invalid private bank restoration succeeded.');
                } catch (\InvalidArgumentException $error) {
                    $trace = json_encode($error->getTrace(), JSON_THROW_ON_ERROR);
                    foreach (['ALLOCATION', 'POSITION', 'EVIDENCE', 'REASON'] as $key) {
                        self::assertStringNotContainsString('FICTIONAL.PRIVATE.BANK.' . $key . '.SENTINEL', $trace);
                    }
                }
            }
        } finally {
            ini_set('zend.exception_ignore_args', $previous);
        }
    }

    public function testMandatoryRestorationAuditFailureRollsBackCashAccountJournalAndGlobalIdentity(): void
    {
        $f = $this->fixture();
        $input = $f->input();
        $review = $f->review($input);
        $before = $this->snapshot($f);
        $f->service = $f->make(new class implements \Domain\Audit\Repository\AuditTrail {
            public function record(
                \Domain\Shared\ValueObject\EntityId $actor,
                string $action,
                \Domain\Shared\ValueObject\EntityId $subject
            ): void {
                if ($action === 'pell_cash.restored') {
                    throw new \RuntimeException('Fictional mandatory audit failure.');
                }
            }
            public function forSubject(\Domain\Shared\ValueObject\EntityId $subject): array
            {
                return [];
            }
        });
        $this->refuses(fn() => $f->confirm($review, $input), \RuntimeException::class);
        self::assertSame($before, $this->snapshot($f));
        $f->service = $f->make();
        self::assertSame(3, $f->confirm($review, $input)['version']);
    }

    public function testOriginalRestorationReceiptsSurviveExpiryAndClosedPeriodsUnderCurrentDuties(): void
    {
        $f = $this->fixture();
        $input = $f->input();
        $review = $f->review($input);
        $saved = $f->confirm($review, $input);
        $f->f->posting->p->institution->settings = [];
        $f->f->posting->p->f->sap->sap->aid->g->sis->clock->time = new \DateTimeImmutable('2028-02-01T20:00:00Z');
        self::assertSame($saved, $f->confirm($review, $input));
        $input['requirements_reference'] = 'FICTIONAL.CHANGED.RESTORATION';
        $this->refuses(fn() => $f->confirm($review, $input), \Domain\Shared\Exception\AccessDeniedException::class);
        $f->f->posting->p->f->sap->sap->aid->asOwner();
        $this->refuses(
            fn() => $f->confirm($review, $f->input()),
            \Domain\Shared\Exception\AccessDeniedException::class
        );
    }
}
