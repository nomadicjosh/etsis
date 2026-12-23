<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Aid\ValueObject\PellCashPaymentRules;
use Domain\Finance\ValueObject\AccountId;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\PellCashPaymentFixture;

final class PellCashPaymentTest extends TestCase
{
    private function refuses(callable $work, string $type = \InvalidArgumentException::class): void
    {
        try {
            $work();

        } catch (\Throwable $error) {
            self::assertInstanceOf($type, $error);
            return;
        }
        self::fail('An invalid actual recipient payment succeeded.');
    }

    private function snapshot(PellCashPaymentFixture $f): array
    {
        $s = $f->posting->p->f->sap->sap->aid->g->sis;
        $tables = [];
        foreach (
            ['sis_history_events', 'sis_history_streams', 'sis_history_operations', 'sis_pell_awards',
            'sis_account_balances', 'sis_account_entries', 'sis_account_entry_heads', 'sis_journals'] as $table
        ) {
            $tables[$table] = $s->sql->rows($table);
        }
        return $tables;
    }

    private function outcome(
        PellCashPaymentFixture $f,
        EntityId $id,
        int $version,
        string $kind,
        string $on = '2027-01-06'
    ): array {
        $action = ['kind' => $kind, 'on' => $on, 'reference' => 'FICTIONAL.PRIVATE.ACTUAL.OUTCOME',
            'qualified' => true];
        $review = $f->service->reviewOutcome(
            $f->posting->student,
            2026,
            $id,
            $version,
            $action,
            'Fictional actual recipient payment outcome.'
        );
        $save = fn() => $f->service->confirmOutcome(
            $f->posting->student,
            2026,
            $id,
            $version,
            $action,
            'Fictional actual recipient payment outcome.',
            new EntityId($review['operation_id']),
            $review['review_token']
        );
        $read = fn() => $f->service->confirmedOutcome(
            $f->posting->student,
            2026,
            $id,
            $version,
            $action,
            'Fictional actual recipient payment outcome.',
            new EntityId($review['operation_id']),
            $review['review_token']
        );
        try {
            $read();
            self::fail('A read-back must not exist before the write.');
        } catch (RecordNotFoundException) {
        }
        $saved = $save();
        self::assertSame($saved, $read());
        return [$saved, $save];
    }
    private function fixture(): PellCashPaymentFixture
    {
        require_once dirname(__DIR__) . '/Support/PellCashPaymentFixture.php';
        return new PellCashPaymentFixture();
    }

    public function testActualRecipientPaymentAndParentLinkAccountAndBalancedJournalSaveTogether(): void
    {
        $f = $this->fixture();
        $p = $f->posting;
        $s = $p->p->f->sap->sap->aid->g->sis;
        $old = $s->sql->rows('sis_history_events');
        $grants = $s->sql->rows('sis_aid_packages');
        $input = $f->input();
        $review = $f->review($input);
        try {
            $f->confirmed($review, $input);
            self::fail('A read-back must not exist before the write.');
        } catch (RecordNotFoundException) {
        }
        $saved = $f->confirm($review, $input);
        self::assertSame($saved, $f->confirmed($review, $input));
        $cash = $f->ledger->load(new EntityId($saved['id']));
        self::assertSame('issued', $cash['state']['status']);
        self::assertNull($cash['state']['received_on']);
        self::assertSame('5000', $cash['state']['payment']['cash_after']['outstanding_minor']);
        self::assertSame('2027-01-20', $cash['state']['payment']['cash_after']['lots'][0]['due_on']);
        self::assertSame(-5000, $s->accounts->get(new AccountId($p->account->value))->balance()->minor);
        self::assertSame([$saved['id']], $p->p->ledger->load($p->award)['definition']['cash_ids']);
        self::assertSame($old, array_slice($s->sql->rows('sis_history_events'), 0, count($old)));
        self::assertSame($grants, $s->sql->rows('sis_aid_packages'));
        $operation = PellCashPaymentRules::operation(new EntityId($saved['id']));
        $journalId = $s->ledgerControl()->records->sourceJournal($p->account->value, $operation->value);
        self::assertNotNull($journalId);
        $journal = $s->journalRepository()->get(new \Domain\Finance\ValueObject\JournalId($journalId));
        $lines = [];
        foreach ($journal->lines() as $line) {
            $lines[$line->accountId->value] = $line->amount->minor;
        }
        self::assertSame(-5000, $lines[$f->asset->value]);
        self::assertSame(0, array_sum($lines));
        self::assertSame($saved, $f->confirm($review, $input));
        $verifier = new \Infrastructure\Projection\SqlAccountProjectionVerifier(
            $s->sql,
            \EventStoreFixture::history($s->connection->queryBuilder())
        );
        self::assertSame('verified', $verifier->verify(new AccountId($p->account->value))->status);
    }

    public function testActualCashCanBeOwedAndPaidWhileTheOverallAccountBalanceIsPositive(): void
    {
        $f = $this->fixture();
        $p = $f->posting;
        $s = $p->p->f->sap->sap->aid->g->sis;
        $account = $s->accounts->get(new AccountId($p->account->value));
        $extra = EntityId::generate();
        $account->post(
            $extra,
            \Domain\Finance\Enum\EntryType::Charge,
            new \Domain\Finance\ValueObject\Money(100000, 'USD'),
            $s->access->actor,
            true
        );
        $s->transactions->run(fn() => $s->accounts->save(
            $account,
            $s->financialCommands()->context($s->access->actor, EntityId::generate(), 'Fictional nonallowable charge.')
        ));
        self::assertSame(90000, $account->balance()->minor);
        $input = $f->input();
        $input['cash']['charges'][1]['allowable_minor'] = 0;
        $review = $f->review($input);
        $f->confirm($review, $input, position: 4);
        self::assertSame(95000, $s->accounts->get(new AccountId($p->account->value))->balance()->minor);
        self::assertSame('5000', $review['proposal']['action']['cash_after']['outstanding_minor']);
    }

    public function testLaterCreditsAndPartialCashKeepTheOriginalUnpaidLots(): void
    {
        $f = $this->fixture();
        $p = $f->posting;
        $input = $f->input();
        $first = $f->confirm($f->review($input), $input);
        $context = $f->service->context($p->student, 2026, $p->p->caseId);
        self::assertSame(5000, $context['lots'][0]['outstanding_minor']);
        self::assertSame('2027-01-20', $context['lots'][0]['due_on']);
        self::assertTrue($context['entries'][2]['known_title_iv']);
        $p->save(5000);
        $input = $f->input(7000, 'FICTIONAL.CASH.ALLOCATION.02');
        $input['allocations'] = [['id' => $input['cash']['lots'][0]['id'], 'amount_minor' => 5000],
            ['id' => $input['cash']['lots'][1]['id'], 'amount_minor' => 2000]];
        $saved = $f->confirm($f->review($input), $input, version: 4, position: 5);
        $cash = $f->ledger->load(new EntityId($saved['id']));
        self::assertSame('3000', $cash['state']['payment']['cash_after']['outstanding_minor']);
        self::assertSame('2027-01-20', $cash['state']['payment']['cash_after']['lots'][0]['due_on']);
        self::assertCount(2, $p->p->ledger->load($p->award)['definition']['cash_ids']);
        self::assertNotSame($first['id'], $saved['id']);
    }

    public function testCheckPickupMailingReceiptAndLaterReturnRetainDistinctFactsAndTheOriginalCeiling(): void
    {
        $f = $this->fixture();
        $p = $f->posting;
        $s = $p->p->f->sap->sap->aid->g->sis;
        $input = $f->input();
        $input['method'] = 'check_pickup';
        $review = $f->review($input);
        $saved = $f->confirm($review, $input);
        $id = new EntityId($saved['id']);
        $state = $f->ledger->load($id)['state'];
        self::assertSame('2027-01-27', $state['pickup_due_on']);
        self::assertSame('2027-09-03', $state['unclaimed_due_on']);
        $money = array_map(fn(string $table): array => $s->sql->rows($table), ['sis_account_entries', 'sis_journals']);
        [$mailed, $mailRetry] = $this->outcome($f, $id, 1, 'mailed');
        self::assertNull($f->ledger->load($id)['state']['pickup_due_on']);
        [$received, $receiveRetry] = $this->outcome($f, $id, 2, 'received');
        self::assertSame('received', $f->ledger->load($id)['state']['status']);
        [$failed] = $this->outcome($f, $id, 3, 'failed');
        $state = $f->ledger->load($id)['state'];
        self::assertSame('reconciliation_required', $state['status']);
        self::assertSame('2027-01-06', $state['received_on']);
        self::assertSame('2027-02-20', $state['retry_due_on']);
        self::assertSame('2027-09-03', $state['unclaimed_due_on']);
        self::assertSame($money, array_map(
            fn(string $table): array => $s->sql->rows($table),
            ['sis_account_entries', 'sis_journals']
        ));
        $this->refuses(
            fn() => $f->review($f->input(reference: 'FICTIONAL.OTHER.PAYMENT')),
            \Domain\Shared\Exception\ConcurrentModificationException::class
        );
        $this->refuses(fn() => $p->review(), \Domain\Shared\Exception\ConcurrentModificationException::class);
        $s->clock->time = new \DateTimeImmutable('2027-10-01T20:00:00Z');
        self::assertSame($mailed, $mailRetry());
        self::assertSame($received, $receiveRetry());
        self::assertSame($saved, $f->confirm($review, $input));
    }

    public function testPhysicalCashRequiresActualQualificationsAndCannotLaterBeMarkedAsABankReturn(): void
    {
        $f = $this->fixture();
        $input = $f->input();
        $input['method'] = 'cash';
        foreach (PellCashPaymentRules::QUALIFICATIONS as $key) {
            $invalid = $input;
            $invalid['qualifications'][$key] = false;
            $this->refuses(fn() => $f->review($invalid));
        }
        $saved = $f->confirm($f->review($input), $input);
        $id = new EntityId($saved['id']);
        self::assertSame('received', $f->ledger->load($id)['state']['status']);
        $this->refuses(fn() => $this->outcome($f, $id, 1, 'failed'));
    }

    public function testKnownAllocationIdentityAndExactLotsPreventDuplicateOrInflatedPayments(): void
    {
        $f = $this->fixture();
        $input = $f->input();
        $before = $this->snapshot($f);
        foreach (['amount', 'allocation', 'lot', 'asset'] as $case) {
            $invalid = $input;
            match ($case) {
                'amount' => $invalid['amount_minor'] = 10001,
                'allocation' => $invalid['allocations'][0]['amount_minor'] = 5001,
                'lot' => $invalid['cash']['lots'][0]['created_on'] = '2027-01-07',
                'asset' => $invalid['asset_id'] = $f->posting->counterpart->value,
            };
            $this->refuses(fn() => $f->review($invalid));
            self::assertSame($before, $this->snapshot($f));
        }
        $saved = $f->confirm($f->review($input), $input);
        self::assertSame($saved['id'], PellCashPaymentRules::id(' fictional.cash.allocation.01 ')->value);
        $this->refuses(fn() => $f->review($input), \Domain\Shared\Exception\ConcurrentModificationException::class);
        $this->refuses(
            fn() => $f->review(array_replace($input, ['reference' => ' fictional.cash.allocation.01 '])),
            \Domain\Shared\Exception\ConcurrentModificationException::class
        );
    }

    public function testCashAndOutcomesRecheckCurrentDutiesAndOwnersSeeOnlyCuratedFacts(): void
    {
        $f = $this->fixture();
        $p = $f->posting;
        $a = $p->p->f->sap->sap->aid;
        $input = $f->input();
        $review = $f->review($input);
        $saved = $f->confirm($review, $input);
        $staff = $f->service->show($p->student, 2026);
        self::assertSame($input['reference'], $staff['items'][0]['reference']);
        $a->asOwner();
        $owner = $f->service->show($p->student, 2026, 'owner');
        self::assertSame('issued', $owner['items'][0]['status']);
        foreach (['reference', 'history', 'asset', 'actor_id', 'event_id', 'FICTIONAL.'] as $private) {
            self::assertStringNotContainsString($private, json_encode($owner, JSON_THROW_ON_ERROR));
        }
        $this->refuses(
            fn() => $f->service->show(EntityId::generate(), 2026, 'owner'),
            \Domain\Shared\Exception\RecordNotFoundException::class
        );
        $this->refuses(fn() => $f->confirm($review, $input), \Domain\Shared\Exception\AccessDeniedException::class);
        $this->refuses(
            fn() => $f->service->context($p->student, 2026),
            \Domain\Shared\Exception\AccessDeniedException::class
        );
        $this->refuses(
            fn() => $this->outcome($f, new EntityId($saved['id']), 1, 'received'),
            \Domain\Shared\Exception\AccessDeniedException::class
        );
    }

    public function testUnacceptedStaleAndExpiredProofsCannotPostAndMandatoryAuditRollsEverythingBack(): void
    {
        $f = $this->fixture();
        $p = $f->posting;
        $s = $p->p->f->sap->sap->aid->g->sis;
        $input = $f->input();
        $review = $f->review($input);
        $before = $this->snapshot($f);
        $changed = $input;
        $changed['amount_minor'] = 4000;
        $changed['allocations'][0]['amount_minor'] = 4000;
        $this->refuses(fn() => $f->confirm($review, $changed), \Domain\Shared\Exception\ValidationException::class);
        $s->clock->time = $s->clock->time->modify('+21 minutes');
        $this->refuses(
            fn() => $f->confirm($review, $input),
            \Domain\Shared\Exception\ConcurrentModificationException::class
        );
        self::assertSame($before, $this->snapshot($f));
        $review = $f->review($input);
        $f->service = $f->make(new class implements \Domain\Audit\Repository\AuditTrail {
            public function record(?EntityId $actor, string $action, ?EntityId $subject = null): void
            {
                if ($action === 'pell_cash.posted') {
                    throw new \RuntimeException('Fictional mandatory audit failure.');
                }
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
        });
        $this->refuses(fn() => $f->confirm($review, $input), \RuntimeException::class);
        self::assertSame($before, $this->snapshot($f));
    }

    public function testGenericFinanceControlsCannotReverseOrEditActualCash(): void
    {
        $f = $this->fixture();
        $p = $f->posting;
        $s = $p->p->f->sap->sap->aid->g->sis;
        $saved = $f->confirm($f->review(), $f->input());
        $account = $s->accounts->get(new AccountId($p->account->value));
        $operation = PellCashPaymentRules::operation(new EntityId($saved['id']));
        $this->refuses(fn() => $account->reverse($operation, $s->access->actor), \DomainException::class);
        self::assertFalse($account->canCorrectAmount($operation));
        self::assertSame(-5000, $account->balance()->minor);
    }

    public function testFinalDutyDateAssetAndAccountRoutingChangesRollBackTheCoupledCashWrite(): void
    {
        foreach (['duty', 'date', 'asset', 'routing'] as $mode) {
            $f = $this->fixture();
            $p = $f->posting;
            $a = $p->p->f->sap->sap->aid;
            $s = $a->g->sis;
            $input = $f->input();
            $review = $f->review($input);
            $f->service = $f->make(new class ($f, $mode) implements \Domain\Audit\Repository\AuditTrail {
                public function __construct(private PellCashPaymentFixture $f, private string $mode)
                {
                }
                public function record(EntityId $actor, string $action, EntityId $subject): void
                {
                    if ($action !== 'pell_cash.posted') {
                        return;
                    }
                    $p = $this->f->posting;
                    $a = $p->p->f->sap->sap->aid;
                    $s = $a->g->sis;
                    if ($this->mode === 'duty') {
                        $permission = $s->sql->one('sis_access_permissions', ['name' => 'sis:finance:ledger']);
                        $a->g->roles->assign(
                            \Domain\Access\Enum\GrantKind::UserPermission,
                            $actor,
                            new EntityId($permission['id']),
                            false
                        );
                    } elseif ($this->mode === 'date') {
                        $s->clock->time = $s->clock->time->modify('+1 day');
                    } elseif ($this->mode === 'asset') {
                        $s->sql->update(
                            'sis_ledger_accounts',
                            ['title' => 'Fictional changed cash asset'],
                            ['id' => $this->f->asset->value]
                        );
                    } else {
                        $s->sql->update('sis_student_accounts', ['currency' => 'CAD'], ['id' => $p->account->value]);
                    }
                }
                public function forSubject(EntityId $subject): array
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

    public function testFailedOutcomeAuditRollsBackTheOutcomeWithoutChangingOriginalCash(): void
    {
        $f = $this->fixture();
        $saved = $f->confirm($f->review(), $f->input());
        $before = $this->snapshot($f);
        $f->service = $f->make(new class implements \Domain\Audit\Repository\AuditTrail {
            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                if ($action === 'pell_cash.outcome_recorded') {
                    throw new \RuntimeException('Fictional audit unavailable.');
                }
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
        });
        $this->refuses(fn() => $this->outcome($f, new EntityId($saved['id']), 1, 'failed'), \RuntimeException::class);
        self::assertSame($before, $this->snapshot($f));
        self::assertSame('issued', $f->ledger->load(new EntityId($saved['id']))['state']['status']);
    }

    public function testActualCashRetriesSurviveDisabledSettingsAndClosedCurrentAccounting(): void
    {
        $f = $this->fixture();
        // Disabling new awards cannot erase cash owed from an earlier actual credit.
        $f->posting->p->institution->settings = [];
        $input = $f->input();
        $review = $f->review($input);
        $saved = $f->confirm($review, $input);
        $f->posting->p->institution->settings = [];
        $f->posting->p->f->sap->sap->aid->g->sis->clock->time = new \DateTimeImmutable('2028-01-06T20:00:00Z');
        $before = $this->snapshot($f);
        self::assertSame($saved, $f->confirm($review, $input));
        self::assertSame($before, $this->snapshot($f));
        $changed = $input;
        $changed['requirements_reference'] = 'FICTIONAL.CHANGED';
        $this->refuses(fn() => $f->confirm($review, $changed), \Domain\Shared\Exception\AccessDeniedException::class);
    }

    public function testOutcomeDatesAreActualInstitutionDatesAndKeepTheOriginalCheckCeiling(): void
    {
        $f = $this->fixture();
        $input = $f->input();
        $input['method'] = 'check_mailed';
        $saved = $f->confirm($f->review($input), $input);
        $id = new EntityId($saved['id']);
        $this->refuses(fn() => $this->outcome($f, $id, 1, 'received', '2027-01-07'));
        $this->refuses(fn() => $this->outcome($f, $id, 1, 'received', '2027-01-05'));
        $f->posting->p->f->sap->sap->aid->g->sis->clock->time = new \DateTimeImmutable('2027-08-31T20:00:00Z');
        $this->outcome($f, $id, 1, 'failed', '2027-08-31');
        self::assertSame('2027-09-03', $f->ledger->load($id)['state']['retry_due_on']);
        $this->refuses(fn() => $this->outcome($f, $id, 2, 'received', '2027-08-31'));
    }

    public function testKnownCashCannotBeReclassifiedAndAForgedReceiptCannotPostMoney(): void
    {
        $f = $this->fixture();
        $p = $f->posting;
        $s = $p->p->f->sap->sap->aid->g->sis;
        $saved = $f->confirm($f->review(), $f->input());
        $input = $f->input(reference: 'FICTIONAL.OTHER.CASH');
        $input['cash']['cash_payments'][0]['title_iv'] = false;
        $before = $this->snapshot($f);
        $this->refuses(fn() => $f->review($input));
        self::assertSame($before, $this->snapshot($f));
        $action = $f->ledger->load(new EntityId($saved['id']))['state']['payment'];
        $fakePayment = EntityId::generate()->value;
        $forged = new \Domain\Aid\ValueObject\PellCashReceipt(['kind' => 'pay', 'movement_id' => $fakePayment,
            'credit_allocations' => [],
            'payment_id' => $fakePayment,
            'event_id' => EntityId::generate()->value, 'award_id' => $p->award->value,
                'source_id' => $p->p->caseId->value,
            'account_id' => $p->account->value, 'minor' => 100, 'currency' => 'USD', 'asset' => $action['asset'],
            'posted_on' => '2027-01-06']);
        $this->refuses(fn() => $s->transactions->run(function () use ($s, $p, $forged): void {
            $account = $s->accounts->get(new AccountId($p->account->value));
            $account->post(
                $forged->operation(),
                \Domain\Finance\Enum\EntryType::Refund,
                new \Domain\Finance\ValueObject\Money(100, 'USD'),
                $s->access->actor,
                source: $forged->accountSource()
            );
            $s->accounts->save($account, $s->financialCommands()->context(
                $s->access->actor,
                EntityId::generate(),
                'Fictional forged receipt rejection.'
            ));
        }), \Domain\Shared\EventSourcing\CorruptHistoryException::class);
        self::assertSame($before, $this->snapshot($f));
    }

    public function testPrivateCashValidationDoesNotLeakEvidenceInExceptionArguments(): void
    {
        $f = $this->fixture();
        $previous = ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');
        try {
            $failures = ['qualification', 'missing_source', 'invalid_reference', 'invalid_encoding', 'allocation'];
            foreach ($failures as $failure) {
                $input = $f->input(reference: 'FICTIONAL.PRIVATE.ALLOCATION.SENTINEL');
                $input['cash']['reference'] = 'FICTIONAL.PRIVATE.CASH.SENTINEL';
                $input['requirements_reference'] = 'FICTIONAL.PRIVATE.REQUIREMENTS.SENTINEL';
                if ($failure === 'qualification') {
                    $input['qualifications']['qualified'] = false;
                }
                if ($failure === 'missing_source') {
                    $input['cash']['charges'] = [];
                }
                if ($failure === 'invalid_reference') {
                    $input['reference'] .= "\0";
                }
                if ($failure === 'invalid_encoding') {
                    $input['requirements_reference'] .= "\xFF";
                }
                if ($failure === 'allocation') {
                    $input['allocations'][0]['amount_minor']++;
                }
                try {
                    $f->service->review($f->posting->student, 2026, 2, 3, $input, 'FICTIONAL.PRIVATE.REASON.SENTINEL');
                    self::fail('An invalid private recipient-payment proposal was accepted.');
                } catch (\InvalidArgumentException $error) {
                    $trace = json_encode($error->getTrace(), JSON_THROW_ON_ERROR);
                    foreach (['ALLOCATION', 'CASH', 'REQUIREMENTS', 'REASON'] as $private) {
                        self::assertStringNotContainsString('FICTIONAL.PRIVATE.' . $private . '.SENTINEL', $trace);
                    }
                }
            }
        } finally {
            ini_set('zend.exception_ignore_args', $previous);
        }
    }
}
