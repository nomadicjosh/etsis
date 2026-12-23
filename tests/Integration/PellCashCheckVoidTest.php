<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Aid\ValueObject\PellCashReceipt;
use Domain\Aid\ValueObject\PellCashRestorationRules;
use Domain\Finance\ValueObject\AccountId;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\PellCashCheckVoidFixture;

final class PellCashCheckVoidTest extends TestCase
{
    private function fixture(string $method = 'check_pickup'): PellCashCheckVoidFixture
    {
        require_once dirname(__DIR__) . '/Support/PellCashCheckVoidFixture.php';
        return new PellCashCheckVoidFixture($method);
    }

    private function refuses(callable $work, string $type = \InvalidArgumentException::class): void
    {
        try {
            $work();
        } catch (\Throwable $error) {
            self::assertInstanceOf($type, $error);
            return;
        }
        self::fail('An invalid check disposition succeeded.');
    }

    private function snapshot(PellCashCheckVoidFixture $f): array
    {
        $s = $f->recovery->f->posting->p->f->sap->sap->aid->g->sis;
        $result = [];
        foreach (
            ['sis_history_events', 'sis_history_streams', 'sis_history_operations', 'sis_pell_awards',
            'sis_account_balances', 'sis_account_entries', 'sis_account_entry_heads', 'sis_journals'] as $table
        ) {
            $result[$table] = $s->sql->rows($table);
        }
        return $result;
    }

    public function testActualUnpickedCheckCancellationRestoresBookCashWithoutAnInventedFailureOrBankTransfer(): void
    {
        $f = $this->fixture();
        $cash = $f->recovery->f;
        $p = $cash->posting;
        $s = $p->p->f->sap->sap->aid->g->sis;
        $parent = $p->p->ledger->load($p->award);
        $events = $s->sql->rows('sis_history_events');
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
        $root = $cash->ledger->load($f->recovery->payment);
        $state = $root['state'];
        self::assertSame('unclaimed_pending_return', $state['status']);
        self::assertNull($state['failed_on']);
        self::assertNull($state['retry_due_on']);
        self::assertSame('2027-01-27', $state['unclaimed_on']);
        self::assertSame(5000, $state['voided_minor']);
        self::assertSame(0, $state['restored_minor']);
        self::assertSame([], $state['restorations']);
        self::assertSame('2027-01-27', $state['check_void']['return_due_on']);
        self::assertSame('10000', $state['check_void']['cash_after']['outstanding_minor']);
        self::assertSame('2027-01-20', $state['check_void']['cash_after']['lots'][0]['due_on']);
        self::assertSame($parent, $p->p->ledger->load($p->award));
        self::assertSame($events, array_slice($s->sql->rows('sis_history_events'), 0, count($events)));
        $account = $s->accounts->get(new AccountId($p->account->value));
        self::assertSame(-10000, $account->balance()->minor);
        self::assertSame(5000, $account->entries()[2]['returned_minor']);
        $receipt = PellCashReceipt::fromAction($state['payment'], $state['check_void'], $saved['event_id']);
        $entry = $account->entry($receipt->operation());
        self::assertSame($receipt->facts['movement_id'], $entry['pell_cash_check_void_id']);
        self::assertSame('other', $account->paymentDetails($receipt->operation())->values()['method']);
        $journal = $s->journalRepository()->get($receipt->journalId());
        self::assertCount(2, $journal->lines());
        $lines = [];
        foreach ($journal->lines() as $line) {
            $lines[$line->accountId->value] = $line->amount->minor;
        }
        self::assertSame(5000, $lines[$cash->asset->value]);
        self::assertSame(0, array_sum($lines));
        $verifier = new \Infrastructure\Projection\SqlAccountProjectionVerifier(
            $s->sql,
            \EventStoreFixture::history($s->connection->queryBuilder())
        );
        self::assertSame('verified', $verifier->verify(new AccountId($p->account->value))->status);
    }

    public function testActualProgramReturnConsumesVoidedFundsAndPreservesOriginalDatesWithoutARejectedPayment(): void
    {
        $f = $this->fixture();
        $cash = $f->recovery->f;
        $p = $cash->posting;
        $voidInput = $f->input();
        $voidReview = $f->review($voidInput);
        $void = $f->confirm($voidReview, $voidInput);
        $this->refuses(
            fn() => $cash->review($cash->input(reference: 'FICTIONAL.PREMATURE.CASH')),
            \Domain\Shared\Exception\ConcurrentModificationException::class
        );
        $this->refuses(fn() => $p->review(), \Domain\Shared\Exception\ConcurrentModificationException::class);
        $service = $f->programReturns();
        $context = $service->context($p->student, 2026, $f->recovery->payment);
        self::assertSame(5000, $context['available_minor']);
        self::assertSame('2027-01-27', $context['return_due_on']);
        $input = $f->returnInput();
        $review = $service->review(
            $p->student,
            2026,
            $f->recovery->payment,
            2,
            5,
            3,
            $input,
            'Fictional actual unclaimed Pell program return.'
        );
        self::assertSame('late', $review['proposal']['action']['timeliness']);
        $saved = $service->confirm(
            $p->student,
            2026,
            $f->recovery->payment,
            2,
            5,
            3,
            $input,
            'Fictional actual unclaimed Pell program return.',
            new EntityId($review['operation_id']),
            $review['review_token']
        );
        self::assertSame(3, $saved['version']);
        $state = $cash->ledger->load($f->recovery->payment)['state'];
        self::assertSame('program_returned_pending_cod', $state['status']);
        self::assertNull($state['failed_on']);
        self::assertNull($state['retry_due_on']);
        self::assertSame(0, $state['restored_minor']);
        self::assertSame(5000, $state['voided_minor']);
        self::assertSame('2027-01-20', $state['program_returns'][0]['cash_after']['lots'][0]['due_on']);
        self::assertSame($void, $f->confirm($voidReview, $voidInput));
    }

    public function testPartialForeignUnqualifiedOrInconsistentCheckFactsCannotRestoreBookCash(): void
    {
        $f = $this->fixture();
        $a = $f->recovery->f->posting->p->f->sap->sap->aid;
        $other = $a->g->ledger->addAccount('OTHER.CASH', 'Fictional other cash asset', 'USD', 'asset');
        $before = $this->snapshot($f);
        foreach (['partial', 'asset', 'lot', 'stop', 'unclaimed', 'future', 'prior', 'policy', 'omitted'] as $bad) {
            $input = $f->input();
            match ($bad) {
                'partial' => $input['amount_minor'] = 4999,
                'asset' => $input['asset_id'] = $other->value,
                'lot' => $input['allocations'][0]['id'] = EntityId::generate()->value,
                'stop' => $input['qualifications']['stop_qualified'] = false,
                'unclaimed' => $input['unclaimed_on'] = '2027-01-29',
                'future' => $input['on'] = '2027-01-29',
                'prior' => $input['unclaimed_on'] = '2027-01-05',
                'policy' => $input['policy_due_on'] = '2027-09-04',
                default => null,
            };
            if ($bad === 'omitted') {
                unset($input['policy_due_on']);
            }
            $this->refuses(fn() => $f->review($input));
            self::assertSame($before, $this->snapshot($f));
        }
    }

    public function testEffectiveBankStopPreservesDeliveredCheckHistoryAndAnEarlierPolicyDeadline(): void
    {
        $f = $this->fixture('check_mailed');
        $cash = $f->recovery->f;
        $p = $cash->posting;
        $input = $f->input();
        $this->refuses(fn() => $f->review($input));
        $received = ['kind' => 'received', 'on' => '2027-01-10', 'reference' => 'FICTIONAL.DELIVERED.UNCASHED',
            'qualified' => true];
        $r = $cash->service->reviewOutcome(
            $p->student,
            2026,
            $f->recovery->payment,
            1,
            $received,
            'Fictional check delivery without bank clearing.'
        );
        $cash->service->confirmOutcome(
            $p->student,
            2026,
            $f->recovery->payment,
            1,
            $received,
            'Fictional check delivery without bank clearing.',
            new EntityId($r['operation_id']),
            $r['review_token']
        );
        $input['void_method'] = 'bank_stop';
        $input['policy_due_on'] = '2027-02-01';
        $input['on'] = '2027-01-26';
        $input['unclaimed_on'] = '2027-01-25';
        $f->confirm($f->review($input), $input, version: 2);
        $state = $cash->ledger->load($f->recovery->payment)['state'];
        self::assertSame('2027-01-10', $state['received_on']);
        self::assertNull($state['failed_on']);
        self::assertNull($state['retry_due_on']);
        self::assertSame('2027-01-26', $state['check_void']['on']);
        self::assertSame('2027-01-28', $state['check_void']['posted_on']);
        self::assertSame('2027-02-01', $state['check_void']['return_due_on']);
        self::assertSame('2027-09-03', $state['unclaimed_due_on']);
    }

    public function testKnownCancellationAllocationsAreUniqueAcrossRealChecksAndCannotRestoreEitherTwice(): void
    {
        $f = $this->fixture();
        $cash = $f->recovery->f;
        $first = $f->input();
        $next = array_replace($cash->input(5000, 'FICTIONAL.SECOND.CHECK'), ['method' => 'check_pickup']);
        $second = new EntityId($cash->confirm($cash->review($next), $next, version: 3, position: 4)['id']);
        $first['cash'] = $cash->posting->input()['cash'];
        $review = $f->review($first);
        $saved = $f->confirm($review, $first, position: 5);
        self::assertSame($saved, $f->confirm($review, $first, position: 5));
        $before = $this->snapshot($f);
        $this->refuses(fn() => $f->review($first), \Domain\Shared\Exception\ConcurrentModificationException::class);
        self::assertSame($before, $this->snapshot($f));
        $f->recovery = new \Tests\Support\PellCashRestorationFixture($cash, $second, fail: false);
        $f->service = $f->make();
        $other = $f->input();
        $other['unclaimed_on'] = '2027-01-28';
        $other['reference'] = ' fictional.actual.check.void.01 ';
        $this->refuses(fn() => $f->review($other), \Domain\Shared\Exception\ConcurrentModificationException::class);
        self::assertSame($before, $this->snapshot($f));
        $other['reference'] = 'FICTIONAL.ACTUAL.CHECK.VOID.02';
        self::assertSame(2, $f->confirm($f->review($other), $other, position: 6)['version']);
        self::assertCount(2, $cash->service->show($cash->posting->student, 2026)['items']);
    }

    public function testAuditFailureRollsBackVoidOriginalCashNetJournalAndKnownAllocationReservation(): void
    {
        $f = $this->fixture();
        $input = $f->input();
        $review = $f->review($input);
        $before = $this->snapshot($f);
        $f->service = $f->make(new class implements \Domain\Audit\Repository\AuditTrail {
            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                if ($action === 'pell_cash.check_voided') {
                    throw new \RuntimeException('Fictional required audit unavailable.');
                }
            }
            public function forSubject(EntityId $subject): array
            {
                return [];
            }
        });
        $this->refuses(fn() => $f->confirm($review, $input), \RuntimeException::class);
        self::assertSame($before, $this->snapshot($f));
        $f->service = $f->make();
        self::assertSame(2, $f->confirm($review, $input)['version']);
    }

    public function testFinalDutyDateAssetAndRoutingChangesRollBackTheEntireCheckCancellation(): void
    {
        foreach (['duty', 'date', 'asset', 'routing'] as $mode) {
            $f = $this->fixture();
            $p = $f->recovery->f->posting;
            $s = $p->p->f->sap->sap->aid->g->sis;
            $input = $f->input();
            $review = $f->review($input);
            $f->service = $f->make(new class ($f, $mode) implements \Domain\Audit\Repository\AuditTrail {
                public function __construct(private PellCashCheckVoidFixture $f, private string $mode)
                {
                }
                public function record(EntityId $actor, string $action, EntityId $subject): void
                {
                    if ($action !== 'pell_cash.check_voided') {
                        return;
                    }
                    $p = $this->f->recovery->f->posting;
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
                            ['title' => 'Fictional changed original check asset'],
                            ['id' => $this->f->recovery->f->asset->value]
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

    public function testValidFinancialVoidsCannotUseOutcomeIntakeAndOriginalReceiptsKeepCurrentOwnerDuties(): void
    {
        $f = $this->fixture();
        $cash = $f->recovery->f;
        $p = $cash->posting;
        $input = $f->input();
        $r = new \ReflectionMethod($f->service, 'proposal')->invoke(
            $f->service,
            $p->student,
            2026,
            $f->recovery->payment,
            1,
            4,
            $input,
            'Fictional actual unclaimed check cancellation.',
            'void_check'
        );
        $before = $this->snapshot($f);
        $this->refuses(fn() => $cash->service->reviewOutcome(
            $p->student,
            2026,
            $f->recovery->payment,
            1,
            $r['proposal']['action'],
            'Fictional prohibited financial bypass.'
        ));
        self::assertSame($before, $this->snapshot($f));
        $review = $f->review($input);
        $saved = $f->confirm($review, $input);
        $this->refuses(fn() => $f->service->confirm(
            $p->student,
            2026,
            $f->recovery->payment,
            1,
            4,
            $input,
            'Fictional actual unclaimed check cancellation.',
            new EntityId($review['operation_id']),
            $review['review_token']
        ), \Domain\Shared\Exception\AccessDeniedException::class);
        $p->p->institution->settings = [];
        $p->p->f->sap->sap->aid->g->sis->clock->time = new \DateTimeImmutable('2028-01-01T20:00:00Z');
        self::assertSame($saved, $f->confirm($review, $input));
        $p->p->f->sap->sap->aid->asOwner();
        $this->refuses(fn() => $f->confirm($review, $input), \Domain\Shared\Exception\AccessDeniedException::class);
        $owner = $cash->service->show($p->student, 2026, 'owner');
        self::assertSame(5000, $owner['items'][0]['voided_minor']);
        self::assertSame(0, $owner['items'][0]['restored_minor']);
        self::assertSame('2027-01-27', $owner['items'][0]['unclaimed_on']);
        self::assertSame('2027-01-28', $owner['items'][0]['voided_on']);
        self::assertArrayNotHasKey('history', $owner['items'][0]);
        self::assertStringNotContainsString('FICTIONAL.', json_encode($owner, JSON_THROW_ON_ERROR));
    }

    public function testChangedLedgerTimezoneCannotMoveAReissuedChecksActualIssueCeilingOrCancellationDate(): void
    {
        require_once dirname(__DIR__) . '/Support/PellCashReissueFixture.php';
        $r = new \Tests\Support\PellCashReissueFixture();
        $cash = $r->bank->f;
        $p = $cash->posting;
        $s = $p->p->f->sap->sap->aid->g->sis;
        $original = $cash->ledger->load($r->bank->payment)['state']['payment']['accounting']['timezone'];
        $d = $s->ledgerControl()->book('USD')['definition'];
        $rows = static function (array $map): array {
            $result = [];
            foreach ($map as $key => $account) {
                $result[] = ['key' => $key, 'account_id' => $account['id']];
            }
            return $result;
        };
        $mapping = $s->studentLedger()->reviewMapping(
            'USD',
            'Asia/Tokyo',
            $d['receivable']['code'],
            $d['receivable']['title'],
            new EntityId($d['charge']['id']),
            new EntityId($d['payment']['id']),
            new EntityId($d['refund']['id']),
            $rows($d['charge_sources']),
            $rows($d['payment_methods']),
            'Fictional current ledger timezone publication.'
        );
        $s->studentLedger()->confirm($mapping['review_token']);
        $input = array_replace($r->input(), ['method' => 'check_mailed']);
        $review = $cash->review($input);
        self::assertSame($original, $review['proposal']['action']['reissue']['timezone']);
        self::assertSame('2027-01-06', $review['proposal']['action']['reissue']['on']);
        self::assertSame('2027-01-07', $review['proposal']['action']['posted_on']);
        $id = new EntityId($r->confirm($review, $input)['id']);
        $state = $cash->ledger->load($id)['state'];
        self::assertSame('2027-09-03', $state['unclaimed_due_on']);
        $void = new \Tests\Support\PellCashRestorationFixture($cash, $id, fail: false);
        $context = $void->service->context($p->student, 2026, $id, kind: 'void_check');
        self::assertSame($original, $context['original_timezone']);
        self::assertSame('2027-01-06', $context['original_today']);
        self::assertSame('2027-01-06', $context['original_on']);
        self::assertSame('2027-01-07', $context['posted_on']);
        $input = $void->input(reference: 'FICTIONAL.TIMEZONE.CHECK.VOID');
        $input += ['unclaimed_on' => '2027-01-06', 'void_method' => 'bank_stop', 'policy_due_on' => null];
        $input['qualifications'] = array_fill_keys(PellCashRestorationRules::VOID_QUALIFICATIONS, true);
        $review = $void->service->review(
            $p->student,
            2026,
            $id,
            1,
            6,
            $input,
            'Fictional effective original-zone bank stop.',
            kind: 'void_check'
        );
        $void->service->confirm(
            $p->student,
            2026,
            $id,
            1,
            6,
            $input,
            'Fictional effective original-zone bank stop.',
            new EntityId($review['operation_id']),
            $review['review_token'],
            kind: 'void_check'
        );
        self::assertSame('2027-01-06', $cash->ledger->load($id)['state']['check_void']['on']);
    }

    public function testPrivateCancellationValidationKeepsEvidenceOutOfDiagnosticArguments(): void
    {
        $f = $this->fixture();
        $previous = ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');
        try {
            foreach (['stop', 'encoding', 'amount'] as $bad) {
                $input = $f->input();
                $input['reference'] = 'FICTIONAL.PRIVATE.VOID.ALLOCATION.SENTINEL';
                $input['requirements_reference'] = 'FICTIONAL.PRIVATE.VOID.EVIDENCE.SENTINEL';
                if ($bad === 'stop') {
                    $input['qualifications']['stop_qualified'] = false;
                } elseif ($bad === 'encoding') {
                    $input['requirements_reference'] .= "\xFF";
                } else {
                    $input['amount_minor'] = 4999;
                }
                try {
                    $f->service->review(
                        $f->recovery->f->posting->student,
                        2026,
                        $f->recovery->payment,
                        1,
                        4,
                        $input,
                        'FICTIONAL.PRIVATE.VOID.REASON.SENTINEL',
                        kind: 'void_check'
                    );
                    self::fail('An invalid private check cancellation succeeded.');
                } catch (\InvalidArgumentException $error) {
                    $trace = json_encode($error->getTrace(), JSON_THROW_ON_ERROR);
                    foreach (['ALLOCATION', 'EVIDENCE', 'REASON'] as $key) {
                        self::assertStringNotContainsString('FICTIONAL.PRIVATE.VOID.' . $key . '.SENTINEL', $trace);
                    }
                }
            }
        } finally {
            ini_set('zend.exception_ignore_args', $previous);
        }
    }

    public function testEftAndPhysicalCashCannotBeRepresentedAsNeverClearedChecks(): void
    {
        foreach (['eft', 'cash'] as $method) {
            $f = $this->fixture($method);
            $before = $this->snapshot($f);
            $this->refuses(fn() => $f->review());
            self::assertSame($before, $this->snapshot($f));
        }
    }

    public function testUnpairedVoidFactsCannotEstablishAvailableMoneyOrAnOwnerBalance(): void
    {
        $f = $this->fixture();
        $cash = $f->recovery->f;
        $p = $cash->posting;
        $s = $p->p->f->sap->sap->aid->g->sis;
        $r = new \ReflectionMethod($f->service, 'proposal')->invoke(
            $f->service,
            $p->student,
            2026,
            $f->recovery->payment,
            1,
            4,
            $f->input(),
            'Fictional intentionally unpaired check cancellation.',
            'void_check'
        );
        $q = $r['proposal'];
        $s->transactions->run(fn() => $cash->ledger->record(
            $f->recovery->payment,
            1,
            $q['action'],
            $q['basis_hash'],
            $q['input_hash'],
            $s->financialCommands()->context(
                $s->access->actor,
                EntityId::generate(),
                $q['reason']
            )
        ));
        $before = $this->snapshot($f);
        $this->refuses(
            fn() => $f->programReturns()->context($p->student, 2026, $f->recovery->payment),
            \Domain\Shared\EventSourcing\CorruptHistoryException::class
        );
        $this->refuses(
            fn() => $cash->service->show($p->student, 2026),
            \Domain\Shared\EventSourcing\CorruptHistoryException::class
        );
        $p->p->f->sap->sap->aid->asOwner();
        $this->refuses(
            fn() => $cash->service->show($p->student, 2026, 'owner'),
            \Domain\Shared\EventSourcing\CorruptHistoryException::class
        );
        self::assertSame($before, $this->snapshot($f));
    }

    public function testRestoredAndVoidedPellCashCannotBecomeOrdinaryRefundAllocations(): void
    {
        require_once dirname(__DIR__) . '/Support/PellCashRestorationFixture.php';
        foreach (['restore', 'void_check'] as $kind) {
            if ($kind === 'restore') {
                $bank = new \Tests\Support\PellCashRestorationFixture();
                $saved = $bank->confirm($bank->review(), $bank->input());
                $cash = $bank->f;
                $id = $bank->payment;
                $action = $cash->ledger->load($id)['state']['restorations'][0];
            } else {
                $f = $this->fixture();
                $input = $f->input();
                $saved = $f->confirm($f->review($input), $input);
                $cash = $f->recovery->f;
                $id = $f->recovery->payment;
                $action = $cash->ledger->load($id)['state']['check_void'];
            }
            $s = $cash->posting->p->f->sap->sap->aid->g->sis;
            $account = $s->accounts->get(new AccountId($cash->posting->account->value));
            $receipt = PellCashReceipt::fromAction(
                $cash->ledger->load($id)['state']['payment'],
                $action,
                $saved['event_id']
            );
            self::assertFalse($account->canRefundPayment($receipt->operation()));
            self::assertSame(0, $account->paymentRefundSummary($receipt->operation())['remaining_refundable_minor']);
            $this->refuses(
                fn() => $account->post(
                    EntityId::generate(),
                    \Domain\Finance\Enum\EntryType::Refund,
                    new \Domain\Finance\ValueObject\Money(5000, 'USD'),
                    $s->access->actor,
                    allocation: \Domain\Finance\ValueObject\RefundAllocation::forPayment($receipt->operation(), 5000)
                ),
                \DomainException::class
            );
            self::assertFalse($account->hasRecordedEvents());
        }
    }
}
