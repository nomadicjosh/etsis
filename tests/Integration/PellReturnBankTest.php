<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Aid\ValueObject\PellReturnBankRules;
use Domain\Finance\ValueObject\AccountId;
use Domain\Finance\ValueObject\JournalId;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\PellReturnBankFixture;

final class PellReturnBankTest extends TestCase
{
    private function fixture(): PellReturnBankFixture
    {
        require_once dirname(__DIR__) . '/Support/PellReturnBankFixture.php';
        return new PellReturnBankFixture();
    }

    private function refuses(callable $work, string $type = \InvalidArgumentException::class): void
    {
        try {
            $work();
        } catch (\Throwable $error) {
            self::assertInstanceOf($type, $error);
            return;
        }
        self::fail('An invalid G5 bank action succeeded.');
    }

    private function snapshot(PellReturnBankFixture $f): array
    {
        $s = $f->returns->bank->f->posting->p->f->sap->sap->aid->g->sis;
        $result = [];
        foreach (
            ['sis_history_events', 'sis_history_streams', 'sis_history_operations', 'sis_pell_awards',
            'sis_account_balances', 'sis_account_entries', 'sis_account_entry_heads', 'sis_journals'] as $table
        ) {
            $result[$table] = $s->sql->rows($table);
        }
        return $result;
    }

    public function testRejectedReturnRecoveryAndActualRetryNeverReduceOrCreditTheStudentTwice(): void
    {
        $f = $this->fixture();
        $cash = $f->returns->bank->f;
        $p = $cash->posting;
        $s = $p->p->f->sap->sap->aid->g->sis;
        $account = $s->accounts->get(new AccountId($p->account->value))->entries();
        $parent = $p->p->ledger->load($p->award);
        $events = $s->sql->rows('sis_history_events');
        $failed = $f->input('return_bank_failed');
        $review = $f->review($failed);
        try {
            $f->confirmed($review, $failed, 4);
            self::fail('A read-back must not exist before the write.');
        } catch (RecordNotFoundException) {
        }
        $saved = $f->confirm($review, $failed, 4);
        self::assertSame($saved, $f->confirmed($review, $failed, 4));
        self::assertSame($saved, $f->confirm($review, $failed, 4));
        self::assertSame(
            'program_return_bank_reconciliation',
            $cash->ledger->load($f->returns->bank->payment)['state']['status']
        );
        $recovery = $f->input('return_bank_recovered');
        $reviewRecovery = $f->review($recovery);
        $f->confirm($reviewRecovery, $recovery, 5);
        $retry = $f->input('return_bank_retry');
        $reviewRetry = $f->review($retry);
        $f->confirm($reviewRetry, $retry, 6);
        $state = $cash->ledger->load($f->returns->bank->payment)['state'];
        self::assertSame('program_returned_pending_cod', $state['status']);
        self::assertSame(5000, $state['program_reduced_minor']);
        self::assertSame($account, $s->accounts->get(new AccountId($p->account->value))->entries());
        self::assertSame($parent, $p->p->ledger->load($p->award));
        self::assertSame($events, array_slice($s->sql->rows('sis_history_events'), 0, count($events)));
        $bank = PellReturnBankRules::summary(PellReturnBankRules::timeline($state)[$f->returnId]);
        self::assertSame(0, $bank['held_minor']);
        self::assertSame(0, $bank['failed_unrecovered_minor']);
        self::assertSame(5000, $bank['current_attempt_minor']);
        self::assertSame(0, $bank['settled_minor']);
        foreach ([$reviewRecovery, $reviewRetry] as $review) {
            $a = $review['proposal']['action'];
            $journal = $s->journalRepository()->get(new JournalId($a['journal_id']));
            self::assertCount(2, $journal->lines());
            self::assertNotContains(
                $s->ledgerControl()->book('USD')['definition']['receivable']['id'],
                array_map(fn($line) => $line->accountId->value, $journal->lines())
            );
            self::assertSame(0, array_sum(array_map(fn($line) => $line->amount->minor, $journal->lines())));
        }
    }

    public function testLaterSettlementPreservesTheInitialUnknownDateWithoutAnotherStudentOrBankPosting(): void
    {
        $f = $this->fixture();
        $cash = $f->returns->bank->f;
        $p = $cash->posting;
        $s = $p->p->f->sap->sap->aid->g->sis;
        $before = $s->accounts->get(new AccountId($p->account->value))->entries();
        $journals = $s->sql->rows('sis_journals');
        $input = $f->input('return_bank_settled');
        $s->clock->time = new \DateTimeImmutable('2028-01-01T20:00:00Z');
        $p->p->institution->settings = [];
        $review = $f->review($input);
        $saved = $f->confirm($review, $input, 4);
        $state = $cash->ledger->load($f->returns->bank->payment)['state'];
        self::assertNull($state['program_returns'][0]['settled_on']);
        self::assertSame(
            '2027-01-07',
            PellReturnBankRules::timeline($state)[$f->returnId]['attempts'][$f->returnId]['settled_on']
        );
        self::assertSame($before, $s->accounts->get(new AccountId($p->account->value))->entries());
        self::assertSame($journals, $s->sql->rows('sis_journals'));
        $s->clock->time = $s->clock->time->modify('+1 day');
        self::assertSame($saved, $f->confirm($review, $input, 4));
        $p->p->f->sap->sap->aid->asOwner();
        $owner = $cash->service->show($p->student, 2026, 'owner');
        self::assertSame(15000, $owner['net_pell_minor']);
        self::assertSame(5000, $owner['program_reduced_minor']);
        self::assertSame(5000, $owner['items'][0]['program_returns'][0]['bank']['settled_minor']);
        self::assertArrayNotHasKey('id', $owner['items'][0]['program_returns'][0]['bank']['attempts'][0]);
        self::assertStringNotContainsString('FICTIONAL.', json_encode($owner, JSON_THROW_ON_ERROR));
    }

    public function testRejectionDoesNotAssumeRecoveredFundsAndNeverDebitedMoneyIsASeparateBookCorrection(): void
    {
        $f = $this->fixture();
        $cash = $f->returns->bank->f;
        $s = $cash->posting->p->f->sap->sap->aid->g->sis;
        $journals = $s->sql->rows('sis_journals');
        $failed = $f->input('return_bank_failed');
        $f->confirm($f->review($failed), $failed, 4);
        $state = $cash->ledger->load($f->returns->bank->payment)['state'];
        $bank = PellReturnBankRules::summary(PellReturnBankRules::timeline($state)[$f->returnId]);
        self::assertSame(5000, $bank['failed_unrecovered_minor']);
        self::assertSame(0, $bank['held_minor']);
        self::assertSame($journals, $s->sql->rows('sis_journals'));
        $this->refuses(fn() => $f->review($f->input('return_bank_retry')));
        $recovery = $f->input('return_bank_recovered');
        $recovery['method'] = 'never_debited';
        $f->confirm($f->review($recovery), $recovery, 5);
        $state = $cash->ledger->load($f->returns->bank->payment)['state'];
        $bank = PellReturnBankRules::summary(PellReturnBankRules::timeline($state)[$f->returnId]);
        self::assertSame(0, $bank['failed_unrecovered_minor']);
        self::assertSame(5000, $bank['held_minor']);
        self::assertSame('never_debited', $state['return_bank_actions'][1]['method']);
        $settled = $f->input('return_bank_settled');
        $settled['on'] = '2027-01-06';
        $this->refuses(fn() => $f->review($settled));
    }

    public function testKnownSettlementAndLaterBankFailureAreRetainedWithActualReturnedFunds(): void
    {
        $f = $this->fixture();
        $settled = $f->input('return_bank_settled');
        $f->confirm($f->review($settled), $settled, 4);
        $failed = $f->input('return_bank_failed');
        $failed['on'] = '2027-01-08';
        $f->confirm($f->review($failed), $failed, 5);
        $recovery = $f->input('return_bank_recovered');
        $recovery['on'] = '2027-01-08';
        $recovery['method'] = 'never_debited';
        $before = $this->snapshot($f);
        $this->refuses(fn() => $f->review($recovery));
        self::assertSame($before, $this->snapshot($f));
        $recovery['method'] = 'bank_return';
        $f->confirm($f->review($recovery), $recovery, 6);
        $state = $f->returns->bank->f->ledger->load($f->returns->bank->payment)['state'];
        $bank = PellReturnBankRules::timeline($state)[$f->returnId];
        self::assertSame('2027-01-07', $bank['attempts'][$f->returnId]['settled_on']);
        self::assertSame('2027-01-08', $bank['attempts'][$f->returnId]['failed_on']);
        self::assertSame(5000, PellReturnBankRules::summary($bank)['held_minor']);
        self::assertSame(0, PellReturnBankRules::summary($bank)['settled_minor']);
    }

    public function testPartialRecoveriesAndOneCentRetriesConserveEachOriginalLiabilityAllocation(): void
    {
        $f = $this->fixture();
        $failed = $f->input('return_bank_failed');
        $f->confirm($f->review($failed), $failed, 4);
        $first = $f->input('return_bank_recovered', 2000, 'FICTIONAL.RECOVERY.01');
        $firstReview = $f->review($first);
        $f->confirm($firstReview, $first, 5);
        $second = $f->input('return_bank_recovered', 3000, 'FICTIONAL.RECOVERY.02');
        $secondReview = $f->review($second);
        $f->confirm($secondReview, $second, 6);
        $version = 7;
        foreach ([1999, 1, 3000] as $n => $minor) {
            $input = $f->input('return_bank_retry', $minor, 'FICTIONAL.RETRY.' . $n);
            if ($n === 2) {
                $input['allocations'][0]['recovery_id'] = $secondReview['proposal']['action']['movement_id'];
            }
            $f->confirm($f->review($input), $input, $version++);
        }
        $state = $f->returns->bank->f->ledger->load($f->returns->bank->payment)['state'];
        $bank = PellReturnBankRules::summary(PellReturnBankRules::timeline($state)[$f->returnId]);
        self::assertSame(5000, $bank['current_attempt_minor']);
        self::assertSame(0, $bank['held_minor']);
        self::assertSame(0, $bank['failed_unrecovered_minor']);
        self::assertCount(4, $bank['attempts']);
        self::assertSame(5000, $state['program_reduced_minor']);
        self::assertSame('program_returned_pending_cod', $state['status']);
        $this->refuses(fn() => $f->review($f->input('return_bank_retry', 1, 'FICTIONAL.OVERSPENT.RETRY')));
    }

    public function testKnownIncomingAndOutgoingAllocationsRemainUniqueAcrossExistingPellMoneyPaths(): void
    {
        $f = $this->fixture();
        $failed = $f->input('return_bank_failed');
        $f->confirm($f->review($failed), $failed, 4);
        $before = $this->snapshot($f);
        $input = $f->input('return_bank_recovered', reference: ' fictional.bank.restoration.allocation.01 ');
        $this->refuses(fn() => $f->review($input), \Domain\Shared\Exception\ConcurrentModificationException::class);
        self::assertSame($before, $this->snapshot($f));
        $input = $f->input('return_bank_recovered');
        $f->confirm($f->review($input), $input, 5);
        foreach ([' fictional.cash.allocation.01 ', ' fictional.actual.g5.allocation.01 '] as $reference) {
            $input = $f->input('return_bank_retry', reference: $reference);
            $this->refuses(fn() => $f->review($input), \Domain\Shared\Exception\ConcurrentModificationException::class);
        }
        $retry = $f->input('return_bank_retry', reference: 'FICTIONAL.ACTUAL.RETRY.UNIQUE');
        $f->confirm($f->review($retry), $retry, 6);
        $cash = $f->returns->bank->f;
        $this->refuses(
            fn() => $cash->review($cash->input(reference: ' fictional.actual.retry.unique ')),
            \Domain\Shared\Exception\ConcurrentModificationException::class
        );
    }
    public function testFinalDutyDateAssetLiabilityAndRoutingChangesRollBackAllBankRecoveryFacts(): void
    {
        foreach (['duty', 'date', 'asset', 'liability', 'routing'] as $mode) {
            $f = $this->fixture();
            $failed = $f->input('return_bank_failed');
            $f->confirm($f->review($failed), $failed, 4);
            $p = $f->returns->bank->f->posting;
            $s = $p->p->f->sap->sap->aid->g->sis;
            $input = $f->input('return_bank_recovered');
            $review = $f->review($input);
            $f->service = $f->make(new class ($f, $mode) implements \Domain\Audit\Repository\AuditTrail {
                public function __construct(private PellReturnBankFixture $f, private string $mode)
                {
                }
                public function record(EntityId $actor, string $action, EntityId $subject): void
                {
                    if ($action !== 'pell_return_bank.recorded') {
                        return;
                    }
                    $p = $this->f->returns->bank->f->posting;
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
                    } elseif (in_array($this->mode, ['asset', 'liability'], true)) {
                        $s->sql->update(
                            'sis_ledger_accounts',
                            ['title' => 'Fictional changed accounting target'],
                            ['id' => $this->mode === 'asset'
                                ? $this->f->returns->bank->f->asset->value
                                : $p->counterpart->value]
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
            $this->refuses(fn() => $f->confirm($review, $input, 5), match ($mode) {
                'duty' => \Domain\Shared\Exception\AccessDeniedException::class,
                'routing' => \Domain\Shared\EventSourcing\CorruptHistoryException::class,
                default => \Domain\Shared\Exception\ConcurrentModificationException::class,
            });
            self::assertSame($before, $snapshot());
        }
    }


    public function testRequiredAuditFailureRollsBackBankMoneyPeriodAndGlobalIdentity(): void
    {
        $f = $this->fixture();
        $failed = $f->input('return_bank_failed');
        $f->confirm($f->review($failed), $failed, 4);
        $input = $f->input('return_bank_recovered');
        $review = $f->review($input);
        $before = $this->snapshot($f);
        $f->service = $f->make(new class implements \Domain\Audit\Repository\AuditTrail {
            public function record(
                \Domain\Shared\ValueObject\EntityId $actor,
                string $action,
                \Domain\Shared\ValueObject\EntityId $subject
            ): void {
                if ($action === 'pell_return_bank.recorded') {
                    throw new \RuntimeException('Fictional mandatory bank audit unavailable.');
                }
            }
            public function forSubject(\Domain\Shared\ValueObject\EntityId $subject): array
            {
                return [];
            }
        });
        $this->refuses(fn() => $f->confirm($review, $input, 5), \RuntimeException::class);
        self::assertSame($before, $this->snapshot($f));
        $f->service = $f->make();
        self::assertSame(6, $f->confirm($review, $input, 5)['version']);
    }

    public function testCompetingRecoveriesCannotOverspendAndAcceptedMoneyReceiptSurvivesClosure(): void
    {
        $f = $this->fixture();
        $failed = $f->input('return_bank_failed');
        $f->confirm($f->review($failed), $failed, 4);
        $first = $f->input('return_bank_recovered', 2000);
        $second = $f->input('return_bank_recovered', 3000, 'FICTIONAL.SECOND.RECOVERY');
        $a = $f->review($first);
        $b = $f->review($second);
        $saved = $f->confirm($a, $first, 5);
        $before = $this->snapshot($f);
        $this->refuses(
            fn() => $f->confirm($b, $second, 5),
            \Domain\Shared\Exception\ConcurrentModificationException::class
        );
        self::assertSame($before, $this->snapshot($f));
        $f->confirm($f->review($second), $second, 6);
        $p = $f->returns->bank->f->posting;
        $s = $p->p->f->sap->sap->aid->g->sis;
        $p->p->institution->settings = [];
        $s->clock->time = new \DateTimeImmutable('2028-01-09T20:00:00Z');
        self::assertSame($saved, $f->confirm($a, $first, 5));
        $p->p->f->sap->sap->aid->asOwner();
        $this->refuses(fn() => $f->confirm($a, $first, 5), \Domain\Shared\Exception\AccessDeniedException::class);
    }

    public function testInvalidDatesSourcesAmountsAndPrivateMalformedEvidenceCannotWriteBankFacts(): void
    {
        $f = $this->fixture();
        $failed = $f->input('return_bank_failed');
        $f->confirm($f->review($failed), $failed, 4);
        $before = $this->snapshot($f);
        $previous = ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');
        try {
            foreach (
                ['future', 'before_failure', 'foreign_credit', 'excess', 'qualification', 'private', 'row'] as $mode
            ) {
                $input = $f->input('return_bank_recovered');
                if ($mode === 'future') {
                    $input['on'] = '2027-01-10';
                }
                if ($mode === 'before_failure') {
                    $input['on'] = '2027-01-06';
                }
                if ($mode === 'foreign_credit') {
                    $input['allocations'][0]['credit_id'] = \Domain\Shared\ValueObject\EntityId::generate()->value;
                }
                if ($mode === 'excess') {
                    $input['allocations'][0]['amount_minor'] = 5001;
                }
                if ($mode === 'qualification') {
                    $input['qualifications']['funds_qualified'] = false;
                }
                if ($mode === 'private') {
                    $input['reference'] = str_repeat('FICTIONAL.PRIVATE.BANK.SENTINEL.', 10);
                }
                if ($mode === 'row') {
                    $input['allocations'][0] = 'FICTIONAL.PRIVATE.BANK.SENTINEL.';
                }
                try {
                    $f->review($input);
                    self::fail('Invalid bank evidence was accepted.');
                } catch (\InvalidArgumentException $error) {
                    self::assertStringNotContainsString('FICTIONAL.PRIVATE.BANK.SENTINEL.', (string) $error);
                }
                self::assertSame($before, $this->snapshot($f));
            }
        } finally {
            ini_set('zend.exception_ignore_args', $previous);
        }
    }

    public function testUnpairedBankMoneyCannotEstablishAvailableFundsInStaffOrOwnerReads(): void
    {
        $f = $this->fixture();
        $cash = $f->returns->bank->f;
        $p = $cash->posting;
        $s = $p->p->f->sap->sap->aid->g->sis;
        $failed = $f->input('return_bank_failed');
        $f->confirm($f->review($failed), $failed, 4);
        $input = $f->input('return_bank_recovered');
        $proposal = $f->review($input)['proposal'];
        $operation = EntityId::generate();
        $context = new \Domain\Shared\EventSourcing\EventContext(
            $s->access->actor,
            $s->clock->now(),
            $operation,
            $operation,
            reason: 'Fictional incomplete source receipt.'
        );
        $s->transactions->run(fn() => $cash->ledger->record(
            $f->returns->bank->payment,
            5,
            $proposal['action'],
            $proposal['basis_hash'],
            $proposal['input_hash'],
            $context
        ));
        $this->refuses(
            fn() => $cash->service->show($p->student, 2026),
            \Domain\Shared\EventSourcing\CorruptHistoryException::class
        );
        $p->p->f->sap->sap->aid->asOwner();
        $this->refuses(
            fn() => $cash->service->show($p->student, 2026, 'owner'),
            \Domain\Shared\EventSourcing\CorruptHistoryException::class
        );
    }

    public function testManualReversalCannotEraseAProtectedBankLiabilityMovement(): void
    {
        $f = $this->fixture();
        $cash = $f->returns->bank->f;
        $s = $cash->posting->p->f->sap->sap->aid->g->sis;
        $failed = $f->input('return_bank_failed');
        $f->confirm($f->review($failed), $failed, 4);
        $input = $f->input('return_bank_recovered');
        $review = $f->review($input);
        $f->confirm($review, $input, 5);
        $journal = $s->journalRepository()->get(new JournalId($review['proposal']['action']['journal_id']));
        $before = $this->snapshot($f);
        $journal->reverse($s->access->actor);
        $operation = EntityId::generate();
        $this->refuses(fn() => $s->journalRepository()->save(
            $journal,
            new \Domain\Shared\EventSourcing\EventContext(
                $s->access->actor,
                $s->clock->now(),
                $operation,
                $operation,
                reason: 'Fictional forbidden manual reversal.'
            )
        ), \DomainException::class);
        self::assertSame($before, $this->snapshot($f));
        $verifier = new \Infrastructure\Projection\SqlAccountProjectionVerifier(
            $s->sql,
            \EventStoreFixture::history($s->connection->queryBuilder())
        );
        self::assertSame('verified', $verifier->verify(new AccountId($cash->posting->account->value))->status);
    }
}
