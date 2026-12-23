<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Aid\ValueObject\PellCashReceipt;
use Domain\Finance\ValueObject\AccountId;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\PellCashProgramReturnFixture;

final class PellCashProgramReturnTest extends TestCase
{
    private function fixture(): PellCashProgramReturnFixture
    {
        require_once dirname(__DIR__) . '/Support/PellCashProgramReturnFixture.php';
        return new PellCashProgramReturnFixture();
    }

    private function refuses(callable $work, string $type = \InvalidArgumentException::class): void
    {
        try {
            $work();
        } catch (\Throwable $error) {
            self::assertInstanceOf($type, $error);
            return;
        }
        self::fail('An invalid actual program return succeeded.');
    }

    private function snapshot(PellCashProgramReturnFixture $f): array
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

    public function testActualG5ReturnReducesOnlyItsGenuinePellCreditAndRetainsBothBalancedAccountingComponents(): void
    {
        $f = $this->fixture();
        $cash = $f->bank->f;
        $p = $cash->posting;
        $s = $p->p->f->sap->sap->aid->g->sis;
        $events = $s->sql->rows('sis_history_events');
        $parent = $p->p->ledger->load($p->award);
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
        $root = $cash->ledger->load($f->bank->payment);
        $a = $root['state']['program_returns'][0];
        self::assertSame('program_returned_pending_cod', $root['state']['status']);
        self::assertSame(5000, $root['state']['program_reduced_minor']);
        self::assertSame('15000', $a['cash_after']['title_iv_net_minor']);
        self::assertSame('5000', $a['cash_after']['outstanding_minor']);
        self::assertSame('2027-01-20', $a['cash_after']['lots'][0]['due_on']);
        $account = $s->accounts->get(new AccountId($p->account->value));
        self::assertSame(-5000, $account->balance()->minor);
        self::assertSame(5000, $account->entries()[1]['pell_returned_minor']);
        self::assertSame($parent, $p->p->ledger->load($p->award));
        self::assertSame($events, array_slice($s->sql->rows('sis_history_events'), 0, count($events)));
        $receipt = PellCashReceipt::fromAction($root['state']['payment'], $a, $saved['event_id']);
        $journal = $s->journalRepository()->get($receipt->journalId());
        self::assertCount(4, $journal->lines());
        $liability = array_values(array_filter($journal->lines(), fn($line): bool =>
            $line->accountId->value === $p->counterpart->value));
        self::assertSame([-5000, 5000], array_map(fn($line): int => $line->amount->minor, $liability));
        self::assertSame(0, array_sum(array_map(fn($line): int => $line->amount->minor, $journal->lines())));
        $verifier = new \Infrastructure\Projection\SqlAccountProjectionVerifier(
            $s->sql,
            \EventStoreFixture::history($s->connection->queryBuilder())
        );
        self::assertSame('verified', $verifier->verify(new AccountId($p->account->value))->status);
    }

    public function testPartialReturnsIncludingOneCentRetainOriginalSourcesAndNeverReopenReservations(): void
    {
        $f = $this->fixture();
        $cash = $f->bank->f;
        $p = $cash->posting;
        $first = $f->input(2000);
        $review = $f->review($first);
        $saved = $f->confirm($review, $first);
        self::assertSame('restored_pending_resolution', $cash->ledger->load($f->bank->payment)['state']['status']);
        $second = $f->input(2999, 'FICTIONAL.ACTUAL.G5.ALLOCATION.02');
        $f->confirm($f->review($second), $second, version: 4, position: 6);
        $cent = $f->input(1, 'FICTIONAL.ACTUAL.G5.ALLOCATION.03');
        $f->confirm($f->review($cent), $cent, version: 5, position: 7);
        self::assertSame($saved, $f->confirm($review, $first));
        $summary = $cash->service->show($p->student, 2026);
        self::assertSame(20000, $summary['gross_pell_minor']);
        self::assertSame(5000, $summary['program_reduced_minor']);
        self::assertSame(15000, $summary['net_pell_minor']);
        self::assertSame('program_returned_pending_cod', $summary['items'][0]['status']);
        self::assertSame(20000, \Domain\Aid\ValueObject\PellFinancialActions::paid(
            $p->p->ledger->load($p->award)['definition']
        ));
        $this->refuses(fn() => $f->review($f->input(1, 'FICTIONAL.ALREADY.DISPOSED')));
    }

    public function testKnownOutgoingAllocationsCannotBeReusedForG5OrOrdinaryRecipientCash(): void
    {
        $f = $this->fixture();
        $before = $this->snapshot($f);
        $this->refuses(
            fn() => $f->review($f->input(reference: ' fictional.cash.allocation.01 ')),
            \Domain\Shared\Exception\ConcurrentModificationException::class
        );
        self::assertSame($before, $this->snapshot($f));
        $input = $f->input(2000);
        $f->confirm($f->review($input), $input);
        $before = $this->snapshot($f);
        $this->refuses(fn() => $f->review($input), \Domain\Shared\Exception\ConcurrentModificationException::class);
        $this->refuses(fn() => $f->bank->f->review($f->bank->f->input(
            1000,
            ' fictional.actual.g5.allocation.01 '
        )), \Domain\Shared\Exception\ConcurrentModificationException::class);
        self::assertSame($before, $this->snapshot($f));
    }

    public function testProgramReturnAndReissueCannotConsumeEachOthersRestoredAllocations(): void
    {
        $f = $this->fixture();
        $cash = $f->bank->f;
        $p = $cash->posting;
        $input = $f->input(2000);
        $f->confirm($f->review($input), $input);
        $reissue = $cash->input(3000, 'FICTIONAL.ACTUAL.REISSUE.AFTER.G5');
        $reissue['reissue'] = ['payment_id' => $f->bank->payment->value, 'version' => 4,
            'qualifications' => array_fill_keys(\Domain\Aid\ValueObject\PellCashReissueRules::QUALIFICATIONS, true)];
        $review = $cash->review($reissue);
        $cash->confirm($review, $reissue, version: 3, position: 6);
        $state = $cash->ledger->load($f->bank->payment)['state'];
        self::assertSame('program_returned_pending_cod', $state['status']);
        self::assertSame(2000, $state['program_reduced_minor']);
        self::assertSame(3000, $state['reissued_minor']);
        $this->refuses(fn() => $f->review($f->input(1, 'FICTIONAL.SPENT.G5.ALLOCATION')));
        $this->refuses(fn() => $p->review(), \Domain\Shared\Exception\ConcurrentModificationException::class);
        $ordinary = $cash->input(5000, 'FICTIONAL.OTHER.ACTUAL.OWED.CASH');
        $review = $cash->review($ordinary);
        $cash->confirm($review, $ordinary, version: 4, position: 7);
        self::assertSame('0', $cash->ledger->position($p->p->ledger->load($p->award), $p->account->value)
            ['cash_after']['outstanding_minor']);
    }

    public function testLateKnowledgeKeepsActualInitiationUnknownSettlementAndCurrentAccountingDatesDistinct(): void
    {
        $f = $this->fixture();
        $s = $f->bank->f->posting->p->f->sap->sap->aid->g->sis;
        $s->clock->time = new \DateTimeImmutable('2027-03-01T20:00:00Z');
        $input = $f->input();
        $input['on'] = '2027-02-21';
        $input['settled_on'] = null;
        $saved = $f->confirm($f->review($input), $input);
        $a = $f->bank->f->ledger->load($f->bank->payment)['state']['program_returns'][0];
        self::assertSame('2027-02-20', $a['return_due_on']);
        self::assertSame('late', $a['timeliness']);
        self::assertSame('2027-02-21', $a['on']);
        self::assertNull($a['settled_on']);
        self::assertSame('2027-03-01', $a['posted_on']);
        $receipt = PellCashReceipt::fromAction(
            $f->bank->f->ledger->load($f->bank->payment)['state']['payment'],
            $a,
            $saved['event_id']
        );
        self::assertSame('2027-03-01', $s->journalRepository()->get($receipt->journalId())->postedOn());
    }

    public function testForeignOverallocatedAndUnqualifiedSourcesOrUnknownFutureFactsCannotCreateReturns(): void
    {
        $f = $this->fixture();
        $before = $this->snapshot($f);
        foreach (['source', 'amount', 'cash_lot', 'qualification', 'future', 'settlement', 'prior_issue'] as $bad) {
            $input = $f->input();
            if ($bad === 'source') {
                $input['credit_allocations'][0]['id'] = EntityId::generate()->value;
            }
            if ($bad === 'amount') {
                $input['amount_minor'] = 5001;
            }
            if ($bad === 'cash_lot') {
                $input['allocations'][0]['amount_minor'] = 5001;
            }
            if ($bad === 'qualification') {
                $input['qualifications']['actual_return_qualified'] = false;
            }
            if ($bad === 'future') {
                $input['on'] = '2027-01-07';
                $input['settled_on'] = null;
            }
            if ($bad === 'settlement') {
                $input['settled_on'] = '2027-01-05';
            }
            if ($bad === 'prior_issue') {
                $input['on'] = $input['settled_on'] = '2027-01-05';
            }
            $this->refuses(fn() => $f->review($input));
            self::assertSame($before, $this->snapshot($f));
        }
    }

    public function testMandatoryAuditFailureRollsBackCreditReductionCashReturnJournalAndGlobalIdentity(): void
    {
        $f = $this->fixture();
        $input = $f->input();
        $review = $f->review($input);
        $before = $this->snapshot($f);
        $f->service = $f->make(new class implements \Domain\Audit\Repository\AuditTrail {
            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                if ($action === 'pell_cash.program_returned') {
                    throw new \RuntimeException('Fictional return audit failure.');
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
        self::assertSame(4, $f->confirm($review, $input)['version']);
    }

    public function testOriginalReturnReceiptsAndOwnerAmountsSurviveClosureUnderCurrentDuties(): void
    {
        $f = $this->fixture();
        $cash = $f->bank->f;
        $p = $cash->posting;
        $input = $f->input();
        $review = $f->review($input);
        $saved = $f->confirm($review, $input);
        $p->p->institution->settings = [];
        $p->p->f->sap->sap->aid->g->sis->clock->time = new \DateTimeImmutable('2028-02-01T20:00:00Z');
        self::assertSame($saved, $f->confirm($review, $input));
        $p->p->f->sap->sap->aid->asOwner();
        $this->refuses(fn() => $f->confirm($review, $input), \Domain\Shared\Exception\AccessDeniedException::class);
        $this->refuses(
            fn() => $f->service->context($p->student, 2026, $f->bank->payment),
            \Domain\Shared\Exception\AccessDeniedException::class
        );
        $owner = $cash->service->show($p->student, 2026, 'owner');
        self::assertSame(15000, $owner['net_pell_minor']);
        self::assertSame('2027-01-06', $owner['items'][0]['program_returns'][0]['settled_on']);
        self::assertStringNotContainsString('FICTIONAL.', json_encode($owner, JSON_THROW_ON_ERROR));
    }

    public function testFinalDutyDateAssetLiabilityAndRoutingChangesRollBackAllProgramReturnFacts(): void
    {
        foreach (['duty', 'date', 'asset', 'liability', 'routing'] as $mode) {
            $f = $this->fixture();
            $p = $f->bank->f->posting;
            $s = $p->p->f->sap->sap->aid->g->sis;
            $input = $f->input();
            $review = $f->review($input);
            $f->service = $f->make(new class ($f, $mode) implements \Domain\Audit\Repository\AuditTrail {
                public function __construct(private PellCashProgramReturnFixture $f, private string $mode)
                {
                }
                public function record(EntityId $actor, string $action, EntityId $subject): void
                {
                    if ($action !== 'pell_cash.program_returned') {
                        return;
                    }
                    $p = $this->f->bank->f->posting;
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
                            ['id' => $this->mode === 'asset' ? $this->f->bank->f->asset->value : $p->counterpart->value]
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

    public function testCompetingReviewsRequireFreshPositionsAndCannotBypassAccountingThroughOutcomeIntake(): void
    {
        $f = $this->fixture();
        $cash = $f->bank->f;
        $first = $f->input(2000);
        $second = $f->input(3000, 'FICTIONAL.COMPETING.RETURN.02');
        $a = $f->review($first);
        $b = $f->review($second);
        $f->confirm($a, $first);
        $before = $this->snapshot($f);
        $this->refuses(
            fn() => $f->confirm($b, $second),
            \Domain\Shared\Exception\ConcurrentModificationException::class
        );
        self::assertSame($before, $this->snapshot($f));
        $second = $f->input(3000, 'FICTIONAL.COMPETING.RETURN.02');
        $review = $f->review($second);
        // A fully valid financial action still cannot use the nonfinancial outcome route.
        $r = new \ReflectionMethod($f->service, 'proposal')->invoke(
            $f->service,
            $cash->posting->student,
            2026,
            $f->bank->payment,
            4,
            6,
            3,
            $second,
            'Fictional actual Pell G5 return.'
        );
        $this->refuses(fn() => $cash->service->reviewOutcome(
            $cash->posting->student,
            2026,
            $f->bank->payment,
            4,
            $r['proposal']['action'],
            'Fictional forbidden accounting bypass.'
        ));
        self::assertSame($before, $this->snapshot($f));
        self::assertSame(5, $f->confirm($review, $second, version: 4, position: 6)['version']);
    }

    public function testUnpairedFinancialReturnFactsCannotReleaseNewMoneyOrAppearAsAValidOwnerBalance(): void
    {
        $f = $this->fixture();
        $cash = $f->bank->f;
        $p = $cash->posting;
        $s = $p->p->f->sap->sap->aid->g->sis;
        $r = new \ReflectionMethod($f->service, 'proposal')->invoke(
            $f->service,
            $p->student,
            2026,
            $f->bank->payment,
            3,
            5,
            3,
            $f->input(),
            'Fictional intentionally unpaired return.'
        );
        $q = $r['proposal'];
        $s->transactions->run(fn() => $cash->ledger->record(
            $f->bank->payment,
            3,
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
            fn() => $cash->service->show($p->student, 2026),
            \Domain\Shared\EventSourcing\CorruptHistoryException::class
        );
        $this->refuses(
            fn() => $cash->review($cash->input(reference: 'FICTIONAL.BLOCKED.UNPAIRED.RETURN')),
            \Domain\Shared\EventSourcing\CorruptHistoryException::class
        );
        $p->p->f->sap->sap->aid->asOwner();
        $this->refuses(
            fn() => $cash->service->show($p->student, 2026, 'owner'),
            \Domain\Shared\EventSourcing\CorruptHistoryException::class
        );
        self::assertSame($before, $this->snapshot($f));
    }

    public function testPrivateReturnValidationDoesNotExposeEvidenceInExceptionArguments(): void
    {
        $f = $this->fixture();
        $previous = ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');
        try {
            foreach (['qualification', 'source', 'encoding'] as $bad) {
                $input = $f->input(reference: 'FICTIONAL.PRIVATE.G5.ALLOCATION.SENTINEL');
                $input['cash']['reference'] = 'FICTIONAL.PRIVATE.G5.POSITION.SENTINEL';
                $input['requirements_reference'] = 'FICTIONAL.PRIVATE.G5.EVIDENCE.SENTINEL';
                $input['transfer_reference'] = 'FICTIONAL.PRIVATE.G5.TRANSFER.SENTINEL';
                if ($bad === 'qualification') {
                    $input['qualifications']['qualified'] = false;
                } elseif ($bad === 'source') {
                    $input['credit_allocations'][0]['id'] = EntityId::generate()->value;
                } else {
                    $input['requirements_reference'] .= "\xFF";
                }
                try {
                    $f->service->review(
                        $f->bank->f->posting->student,
                        2026,
                        $f->bank->payment,
                        3,
                        5,
                        3,
                        $input,
                        'FICTIONAL.PRIVATE.G5.REASON.SENTINEL'
                    );
                    self::fail('An invalid private program return succeeded.');
                } catch (\InvalidArgumentException $error) {
                    $trace = json_encode($error->getTrace(), JSON_THROW_ON_ERROR);
                    foreach (['ALLOCATION', 'POSITION', 'EVIDENCE', 'REASON', 'TRANSFER'] as $key) {
                        self::assertStringNotContainsString('FICTIONAL.PRIVATE.G5.' . $key . '.SENTINEL', $trace);
                    }
                }
            }
        } finally {
            ini_set('zend.exception_ignore_args', $previous);
        }
    }
}
