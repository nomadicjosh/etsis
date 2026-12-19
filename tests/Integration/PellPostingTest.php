<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Finance\ValueObject\AccountId;
use Domain\Aid\ValueObject\PellReceipt;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use Tests\Support\PellPostingFixture;

final class PellPostingTest extends TestCase
{
    private function fixture(): PellPostingFixture
    {
        require_once dirname(__DIR__) . '/Support/PellPostingFixture.php';
        return new PellPostingFixture();
    }

    private function refuses(callable $work, string $type = \InvalidArgumentException::class): void
    {
        try {
            $work();
        } catch (\Throwable $error) {
            self::assertInstanceOf($type, $error);
            return;
        }
        self::fail('An invalid Pell account credit succeeded.');
    }

    private function confirm(
        PellPostingFixture $f,
        array $review,
        array $input,
        int $version = 1,
        int $position = 2,
    ): array {
        return $f->service->confirm(
            $f->student,
            2026,
            $version,
            $position,
            $input,
            'Fictional actual Pell account credit.',
            new EntityId($review['operation_id']),
            $review['review_token']
        );
    }

    private function snapshot(PellPostingFixture $f): array
    {
        $s = $f->p->f->sap->sap->aid->g->sis;
        $tables = [];
        foreach (
            ['sis_history_events', 'sis_history_streams', 'sis_history_operations', 'sis_pell_awards',
            'sis_account_balances', 'sis_account_entries', 'sis_account_entry_heads', 'sis_journals'] as $table
        ) {
            $tables[$table] = $s->sql->rows($table);
        }
        return $tables;
    }

    public function testActualPellCreditAndBalancedJournalUseTheApprovedSourceWithoutAnInstitutionalGrant(): void
    {
        $f = $this->fixture();
        $s = $f->p->f->sap->sap->aid->g->sis;
        $packages = $s->sql->rows('sis_aid_packages');
        $before = $s->sql->rows('sis_history_events');
        $saved = $f->save();
        self::assertSame(2, $saved['version']);
        self::assertSame(5000, $s->accounts->get(new AccountId($f->account->value))->balance()->minor);
        $record = $f->p->ledger->load($f->award);
        self::assertCount(1, $record['definition']['financial_actions']);
        self::assertSame($packages, $s->sql->rows('sis_aid_packages'));
        self::assertSame($before, array_slice($s->sql->rows('sis_history_events'), 0, count($before)));
        $action = $record['definition']['financial_actions'][0];
        self::assertSame('2027-01-06', $action['posted_on']);
        self::assertSame('2027-01-21', $action['cod_reporting_due_on']);
        self::assertSame('0', $action['cash_after']['outstanding_minor']);
        $operation = PellReceipt::forAction(new EntityId($action['id']));
        $journalId = $s->ledgerControl()->records->sourceJournal($f->account->value, $operation->value);
        self::assertNotNull($journalId);
        $journal = $s->journalRepository()->get(new \Domain\Finance\ValueObject\JournalId($journalId));
        $lines = [];
        foreach ($journal->lines() as $line) {
            $lines[$line->accountId->value] = $line->amount->minor;
        }
        self::assertSame(5000, $lines[$f->counterpart->value]);
        self::assertSame(-5000, $lines[$s->ledgerControl()->book('USD')['definition']['receivable']['id']]);
        self::assertSame(0, array_sum($lines));
        $verification = new \Infrastructure\Projection\SqlAccountProjectionVerifier(
            $s->sql,
            \EventStoreFixture::history($s->connection->queryBuilder())
        );
        self::assertSame('verified', $verification->verify(new AccountId($f->account->value))->status);
    }

    public function testPostingContextSuppliesActualPeriodAccountSourcesAndOriginalLotsWithoutPrivatePayloads(): void
    {
        $f = $this->fixture();
        $before = $this->snapshot($f);
        $context = $f->service->context($f->student, 2026);
        self::assertSame(1, $context['version']);
        self::assertSame(369750, $context['annual_minor']);
        self::assertSame('2027-01-06', $context['posted_on']);
        self::assertNull($context['periods'][0]['issue']);
        $cash = $f->service->cashContext($f->student, 2026, $f->p->caseId);
        self::assertSame($f->account->value, $cash['account_id']);
        self::assertSame(2, $cash['account_version']);
        self::assertSame(10000, $cash['balance_minor']);
        self::assertSame(10000, $cash['entries'][0]['net_minor']);
        self::assertSame($before, $this->snapshot($f));
        $f->save(20000);
        $cash = $f->service->cashContext($f->student, 2026, $f->p->caseId);
        self::assertTrue($cash['entries'][1]['known_title_iv']);
        self::assertSame(10000, $cash['lots'][0]['outstanding_minor']);
        self::assertSame('2027-01-20', $cash['lots'][0]['due_on']);
        foreach (
            ['funding_reference', 'requirements_reference', 'PRIOR.NOTICE', 'counterpart', 'payment_details'] as $key
        ) {
            self::assertStringNotContainsString($key, json_encode($cash, JSON_THROW_ON_ERROR));
        }
        $this->refuses(
            fn() => $f->service->cashContext($f->student, 2026, EntityId::generate()),
            \Domain\Shared\Exception\RecordNotFoundException::class
        );
        $f->p->f->sap->sap->aid->asOwner();
        $this->refuses(
            fn() => $f->service->context($f->student, 2026),
            \Domain\Shared\Exception\AccessDeniedException::class
        );
        $this->refuses(
            fn() => $f->service->cashContext($f->student, 2026, $f->p->caseId),
            \Domain\Shared\Exception\AccessDeniedException::class
        );
    }

    public function testCounterpartChoicesAreBoundedUsdLiabilitiesAndRequireCurrentDuties(): void
    {
        $f = $this->fixture();
        $a = $f->p->f->sap->sap->aid;
        for ($i = 0; $i < 23; $i++) {
            $a->g->ledger->addAccount('FICT.PELL.' . $i, 'Fictional additional Pell liability', 'USD', 'liability');
        }
        $page = $f->service->counterparts($f->student);
        self::assertCount(20, $page['items']);
        self::assertNotNull($page['next_after']);
        $next = $f->service->counterparts($f->student, new EntityId($page['next_after']));
        $all = [...$page['items'], ...$next['items']];
        self::assertNull($next['next_after']);
        self::assertSame(count($all), count(array_unique(array_column($all, 'id'))));
        self::assertContains($f->counterpart->value, array_column($all, 'id'));
        self::assertNotContains($a->g->income->value, array_column($all, 'id'));
        $a->asOwner();
        $this->refuses(
            fn() => $f->service->counterparts($f->student),
            \Domain\Shared\Exception\AccessDeniedException::class
        );
    }

    public function testMissingPaidAccountRoutingCannotHideOriginalCashOrReplaceTheKnownAccount(): void
    {
        $f = $this->fixture();
        $input = $f->input(20000);
        $review = $f->review($input);
        $saved = $this->confirm($f, $review, $input);
        $missing = new class implements \Domain\Aid\Repository\PellPostingChoices {
            public function account(EntityId $student, EntityId $period): ?array
            {
                return null;
            }

            public function counterparts(?EntityId $after = null, string $kind = 'liability'): array
            {
                return [];
            }
        };
        $f->service = $f->make(choices: $missing);
        $before = $this->snapshot($f);
        $this->refuses(
            fn() => $f->service->context($f->student, 2026),
            \Domain\Shared\EventSourcing\CorruptHistoryException::class
        );
        $this->refuses(
            fn() => $f->service->cashContext($f->student, 2026, $f->p->caseId),
            \Domain\Shared\EventSourcing\CorruptHistoryException::class
        );
        $this->refuses(fn() => $f->review(), \Domain\Shared\EventSourcing\CorruptHistoryException::class);
        self::assertSame($saved, $this->confirm($f, $review, $input));
        self::assertSame($before, $this->snapshot($f));
    }

    public function testAnUnclassifiedActualCreditRequiresAnExplicitFundingChoiceAndOriginalCashLot(): void
    {
        $f = $this->fixture();
        $s = $f->p->f->sap->sap->aid->g->sis;
        $s->clock->time = new \DateTimeImmutable('2027-01-01T20:00:00+00:00');
        $account = $s->accounts->get(new AccountId($f->account->value));
        $operation = EntityId::generate();
        $account->post(
            $operation,
            \Domain\Finance\Enum\EntryType::Payment,
            new \Domain\Finance\ValueObject\Money(20000, 'USD'),
            $s->access->actor,
            true
        );
        $s->transactions->run(fn() => $s->accounts->save($account, $s->financialCommands()->context(
            $s->access->actor,
            EntityId::generate(),
            'Fictional actual separately qualified earlier credit.'
        )));
        $s->clock->time = new \DateTimeImmutable('2027-01-06T20:00:00+00:00');
        $cash = $f->service->cashContext($f->student, 2026, $f->p->caseId);
        self::assertNull($cash['entries'][1]['known_title_iv']);
        $input = $f->input(1000);
        $input['cash']['credits'][0]['title_iv'] = true;
        $this->refuses(fn() => $f->review($input));
        $input['cash']['lots'] = [['id' => EntityId::generate()->value, 'created_on' => '2027-01-01',
            'outstanding_minor' => 10000]];
        $review = $f->review($input);
        $this->confirm($f, $review, $input, position: 3);
        $after = $f->p->ledger->load($f->award)['definition']['financial_actions'][0]['cash_after'];
        self::assertSame('11000', $after['outstanding_minor']);
        self::assertSame('2027-01-19', $after['lots'][0]['due_on']);
        self::assertSame('2027-01-20', $after['lots'][1]['due_on']);
    }

    public function testAContextReadRechecksAuthorityAfterItsRequiredAuditAndReturnsNoPrivateResultOnRevocation(): void
    {
        $f = $this->fixture();
        $s = $f->p->f->sap->sap->aid->g->sis;
        $audit = new class ($f) implements \Domain\Audit\Repository\AuditTrail {
            public function __construct(private PellPostingFixture $fixture)
            {
            }

            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                if ($action !== 'pell_disbursement.context_read') {
                    return;
                }
                $a = $this->fixture->p->f->sap->sap->aid;
                $row = $a->g->sis->sql->one('sis_access_permissions', ['name' => 'sis:aid:disburse']);
                $a->g->roles->assign(
                    \Domain\Access\Enum\GrantKind::UserPermission,
                    $actor,
                    new EntityId($row['id']),
                    false
                );
            }

            public function forSubject(EntityId $subject): array
            {
                return [];
            }
        };
        $before = [$this->snapshot($f), $s->sql->rows('sis_access_user_permissions')];
        $f->service = $f->make($audit);
        $this->refuses(
            fn() => $f->service->context($f->student, 2026),
            \Domain\Shared\Exception\AccessDeniedException::class
        );
        self::assertSame($before, [$this->snapshot($f), $s->sql->rows('sis_access_user_permissions')]);
    }

    public function testInvalidPrivatePostingInputDoesNotAppearInExceptionArguments(): void
    {
        $f = $this->fixture();
        $previous = ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '0');
        try {
            $failures = ['missing_charge', 'cash_qualification', 'notice_qualification', 'unknown_key', 'invalid_text'];
            foreach ($failures as $failure) {
                $input = $f->input();
                $input['funding_reference'] = 'FICTIONAL.PRIVATE.FUNDING.SENTINEL';
                $input['notice']['reference'] = 'FICTIONAL.PRIVATE.NOTICE.SENTINEL';
                $input['cash']['reference'] = 'FICTIONAL.PRIVATE.CASH.SENTINEL';
                if ($failure === 'missing_charge') {
                    $input['cash']['charges'] = [];
                } elseif ($failure === 'cash_qualification') {
                    $input['cash']['qualifications']['cash_qualified'] = false;
                } elseif ($failure === 'notice_qualification') {
                    $input['notice']['qualified'] = false;
                } elseif ($failure === 'invalid_text') {
                    $input['funding_reference'] .= "\0";
                } else {
                    $input['unknown_field'] = true;
                }
                try {
                    $f->service->review($f->student, 2026, 1, 2, $input, 'FICTIONAL.PRIVATE.REASON.SENTINEL');
                    self::fail('An invalid private Pell proposal was accepted.');
                } catch (\InvalidArgumentException $error) {
                    $trace = json_encode($error->getTrace(), JSON_THROW_ON_ERROR);
                    foreach (['FUNDING', 'NOTICE', 'CASH', 'REASON'] as $private) {
                        self::assertFalse(str_contains($trace, 'FICTIONAL.PRIVATE.' . $private . '.SENTINEL'));
                    }
                }
            }
        } finally {
            ini_set('zend.exception_ignore_args', $previous);
        }
    }

    public function testPartialCreditsConsumeTheApprovedPeriodAndKeepIndependentCashDeadlines(): void
    {
        $f = $this->fixture();
        $s = $f->p->f->sap->sap->aid->g->sis;
        $f->save();
        $f->save(20000);
        $record = $f->p->ledger->load($f->award);
        $position = $record['definition']['financial_actions'][1]['cash_after'];
        self::assertSame('15000', $position['outstanding_minor']);
        self::assertSame('2027-01-20', $position['due_on']);
        $oldLot = $position['lots'][0];
        $s->clock->time = $s->clock->time->modify('+1 day');
        $f->save(1000);
        $latest = $f->p->ledger->load($f->award)['definition']['financial_actions'][2]['cash_after'];
        self::assertSame($oldLot, $latest['lots'][0]);
        self::assertSame('2027-01-21', $latest['lots'][1]['due_on']);
        self::assertSame('16000', $latest['outstanding_minor']);
        $before = $this->snapshot($f);
        $this->refuses(fn() => $f->review($f->input(343751)));
        self::assertSame($before, $this->snapshot($f));
        self::assertSame(-16000, $s->accounts->get(new AccountId($f->account->value))->balance()->minor);
    }

    public function testEveryActualQualificationAndPriorNoticeSourceMustBeExplicit(): void
    {
        $f = $this->fixture();
        foreach (array_keys($f->input()['qualifications']) as $flag) {
            $input = $f->input();
            $input['qualifications'][$flag] = false;
            $this->refuses(fn() => $f->review($input));
        }
        foreach (array_keys($f->input()['cash']['qualifications']) as $flag) {
            $input = $f->input();
            $input['cash']['qualifications'][$flag] = false;
            $this->refuses(fn() => $f->review($input));
        }
        foreach (
            ['sent_at' => '2027-01-07T12:00:00+00:00', 'qualified' => false, 'award_minor' => 5000] as $key => $value
        ) {
            $input = $f->input();
            $input['notice'][$key] = $value;
            $this->refuses(fn() => $f->review($input));
        }
        self::assertCount(0, $f->p->ledger->load($f->award)['definition']['financial_actions']);
    }

    public function testAnUnknownPreciseNoticeTimeStaysUnknownWithQualifiedActualPriorDispatch(): void
    {
        $f = $this->fixture();
        $input = $f->input();
        $input['notice']['sent_at'] = null;
        $review = $f->review($input);
        $this->confirm($f, $review, $input);
        $notice = $f->p->ledger->load($f->award)['definition']['financial_actions'][0]['notice'];
        self::assertNull($notice['sent_at']);
        self::assertSame('2026-12-21', $notice['sent_on']);
    }

    public function testBrowserCashAmountsCannotReplaceActualSourcesOrReclassifyKnownPell(): void
    {
        $f = $this->fixture();
        $input = $f->input();
        $input['cash']['charges'][0]['minor'] = 1;
        $this->refuses(fn() => $f->review($input));
        $input = $f->input();
        $input['cash']['charges'] = [];
        $this->refuses(fn() => $f->review($input));
        $f->save(20000);
        $input = $f->input();
        $input['cash']['credits'][0]['title_iv'] = false;
        $this->refuses(fn() => $f->review($input));
        $input = $f->input();
        $input['cash']['lots'][0]['created_on'] = '2027-01-01';
        $this->refuses(fn() => $f->review($input));
    }

    public function testWrongTermCounterpartAmountOrTimingCannotPostMoney(): void
    {
        $f = $this->fixture();
        foreach ([0, -1, 369751, 1.5] as $amount) {
            $input = $f->input();
            $input['amount_minor'] = $amount;
            $this->refuses(fn() => $f->review($input));
        }
        $input = $f->input();
        $input['counterpart_id'] = $f->p->f->sap->sap->aid->g->income->value;
        $this->refuses(fn() => $f->review($input));
        $input = $f->input();
        $input['account_id'] = $f->p->f->sap->sap->aid->account->value;
        $this->refuses(fn() => $f->review($input), \Domain\Shared\Exception\AccessDeniedException::class);
        $s = $f->p->f->sap->sap->aid->g->sis;
        $s->clock->time = new \DateTimeImmutable('2026-12-25T20:00:00+00:00');
        $this->refuses(fn() => $f->review());
        self::assertSame(10000, $s->accounts->get(new AccountId($f->account->value))->balance()->minor);
    }

    public function testActualPellCannotUseOrdinaryEditReversalOrRefundControls(): void
    {
        $f = $this->fixture();
        $f->save(20000);
        $s = $f->p->f->sap->sap->aid->g->sis;
        $account = $s->accounts->get(new AccountId($f->account->value));
        $action = $f->p->ledger->load($f->award)['definition']['financial_actions'][0];
        $operation = PellReceipt::forAction(new EntityId($action['id']));
        self::assertFalse($account->canCorrectAmount($operation));
        self::assertFalse($account->canCorrectPaymentDetails($operation));
        self::assertSame(0, $account->paymentRefundSummary($operation)['remaining_refundable_minor']);
        $this->refuses(fn() => $account->reversalBalance($operation, true), \DomainException::class);
        $this->refuses(fn() => $account->postingBalance(
            \Domain\Finance\Enum\EntryType::Refund,
            new \Domain\Finance\ValueObject\Money(100, 'USD')
        ), \DomainException::class);
        $this->refuses(fn() => $account->postingBalance(
            \Domain\Finance\Enum\EntryType::Refund,
            new \Domain\Finance\ValueObject\Money(100, 'USD'),
            new \Domain\Finance\ValueObject\RefundAllocation([
                ['payment_operation_id' => $operation->value, 'amount_minor' => 100],
            ])
        ), \DomainException::class);
        $this->refuses(fn() => $f->p->save(2));
    }

    public function testOwnerHistoryShowsActualCreditedAmountsWithoutPrivateMonetarySources(): void
    {
        $f = $this->fixture();
        $f->save();
        $view = $f->p->service->show($f->student, 2026, 'owner');
        self::assertSame('partially_disbursed', $view['summary']['status']);
        self::assertSame(5000, $view['summary']['paid_minor']);
        self::assertSame(364750, $view['summary']['reserved_minor']);
        self::assertSame('2027-01-06', $view['summary']['action_on']);
        $privateFields = [
            'financial_actions', 'counterpart', 'cash_input', 'FUNDING', 'PRIOR.NOTICE', 'financial_blocked',
        ];
        foreach ($privateFields as $private) {
            self::assertStringNotContainsString($private, json_encode($view, JSON_THROW_ON_ERROR));
        }
    }

    public function testAcceptedRetriesSurviveExpiryDisabledParticipationAndNoCurrentAccountingPeriod(): void
    {
        $f = $this->fixture();
        $input = $f->input();
        $review = $f->review($input);
        $saved = $this->confirm($f, $review, $input);
        $s = $f->p->f->sap->sap->aid->g->sis;
        $s->clock->time = new \DateTimeImmutable('2028-01-06T20:00:00+00:00');
        $f->p->institution->settings = [];
        $before = $this->snapshot($f);
        self::assertSame($saved, $this->confirm($f, $review, $input));
        self::assertSame($before, $this->snapshot($f));
        $input['amount_minor']++;
        $this->refuses(
            fn() => $this->confirm($f, $review, $input),
            \Domain\Shared\Exception\AccessDeniedException::class
        );
    }

    public function testChangedProofStaleAccountAndExpiredUnacceptedReviewCannotCreditFunds(): void
    {
        $f = $this->fixture();
        $input = $f->input();
        $review = $f->review($input);
        $changed = $input;
        $changed['amount_minor']++;
        $this->refuses(
            fn() => $this->confirm($f, $review, $changed),
            \Domain\Shared\Exception\ValidationException::class
        );
        $this->refuses(
            fn() => $this->confirm($f, $review, $input, 1, 3),
            \Domain\Shared\Exception\ConcurrentModificationException::class
        );
        $s = $f->p->f->sap->sap->aid->g->sis;
        $s->clock->time = $s->clock->time->modify('+21 minutes');
        $before = $this->snapshot($f);
        $this->refuses(
            fn() => $this->confirm($f, $review, $input),
            \Domain\Shared\Exception\ConcurrentModificationException::class
        );
        self::assertSame($before, $this->snapshot($f));
    }

    public function testMandatoryFinalAuditFailureRollsBackPellAccountJournalAndReceiptsTogether(): void
    {
        $f = $this->fixture();
        $input = $f->input();
        $review = $f->review($input);
        $before = $this->snapshot($f);
        $audit = new class implements \Domain\Audit\Repository\AuditTrail {
            public function record(EntityId $actorId, string $action, EntityId $subjectId): void
            {
                if ($action === 'pell_disbursement.posted') {
                    throw new \RuntimeException('Fictional required audit unavailable.');
                }
            }

            public function forSubject(EntityId $subject): array
            {
                return [];
            }
        };
        $f->service = $f->make($audit);
        $this->refuses(fn() => $this->confirm($f, $review, $input), \RuntimeException::class);
        self::assertSame($before, $this->snapshot($f));
        $f->service = $f->make();
        self::assertSame(2, $this->confirm($f, $review, $input)['version']);
    }

    public function testDisbursementAuthorityIsIndependentOfAwardMutationAndCurrentOnAnAcceptedRetry(): void
    {
        $f = $this->fixture();
        $a = $f->p->f->sap->sap->aid;
        $s = $a->g->sis;
        $set = static function (string $permission, bool $allow) use ($a, $s): void {
            $row = $s->sql->one('sis_access_permissions', ['name' => $permission]);
            $a->g->roles->assign(
                \Domain\Access\Enum\GrantKind::UserPermission,
                $s->access->actor,
                new EntityId($row['id']),
                $allow
            );
        };
        $set('sis:aid:award', false);
        $input = $f->input();
        $review = $f->review($input);
        $saved = $this->confirm($f, $review, $input);
        self::assertSame(2, $saved['version']);
        foreach (['sis:aid:disburse', 'sis:finance:post', 'sis:finance:ledger'] as $permission) {
            $set($permission, false);
            $this->refuses(
                fn() => $this->confirm($f, $review, $input),
                \Domain\Shared\Exception\AccessDeniedException::class
            );
            $set($permission, true);
        }
    }

    public function testFinalDutyDateAndCounterpartChangesRollBackEveryFinancialStream(): void
    {
        foreach (['duty', 'date', 'counterpart'] as $mode) {
            $f = $this->fixture();
            $s = $f->p->f->sap->sap->aid->g->sis;
            $input = $f->input();
            $review = $f->review($input);
            $audit = new class ($f, $mode) implements \Domain\Audit\Repository\AuditTrail {
                public function __construct(private PellPostingFixture $fixture, private string $mode)
                {
                }

                public function record(EntityId $actor, string $action, EntityId $subject): void
                {
                    if ($action !== 'pell_disbursement.posted') {
                        return;
                    }
                    $a = $this->fixture->p->f->sap->sap->aid;
                    $s = $a->g->sis;
                    if ($this->mode === 'duty') {
                        $row = $s->sql->one('sis_access_permissions', ['name' => 'sis:aid:disburse']);
                        $a->g->roles->assign(
                            \Domain\Access\Enum\GrantKind::UserPermission,
                            $actor,
                            new EntityId($row['id']),
                            false
                        );
                    } elseif ($this->mode === 'counterpart') {
                        $s->sql->update(
                            'sis_ledger_accounts',
                            ['title' => 'Fictional changed target'],
                            ['id' => $this->fixture->counterpart->value]
                        );
                    } else {
                        $s->clock->time = $s->clock->time->modify('+1 day');
                    }
                }

                public function forSubject(EntityId $subject): array
                {
                    return [];
                }
            };
            $before = [$this->snapshot($f), $s->sql->rows('sis_access_user_permissions'),
                $s->sql->rows('sis_ledger_accounts')];
            $f->service = $f->make($audit);
            $this->refuses(fn() => $this->confirm($f, $review, $input), $mode === 'duty'
                ? \Domain\Shared\Exception\AccessDeniedException::class
                : \Domain\Shared\Exception\ConcurrentModificationException::class);
            self::assertSame($before, [$this->snapshot($f), $s->sql->rows('sis_access_user_permissions'),
                $s->sql->rows('sis_ledger_accounts')]);
        }
    }

    public function testAnUnpaidOriginationRetainsItsActualBasisAfterCreditAndKnownCorrectionsBlockMoreMoney(): void
    {
        require_once dirname(__DIR__) . '/Support/FederalExchangeFixture.php';
        $exchange = new \Tests\Support\FederalExchangeFixture();
        try {
            $file = new EntityId($exchange->prepare()['id']);
            $exchange->action($file, 1, ['kind' => 'handoff', 'qualified' => true]);
            $f = new PellPostingFixture($exchange->f->pell);
            $f->save();
            $original = $exchange->f->pell->service->originationBasis($f->student, 2026, 1, retained: true);
            self::assertSame(1, $original['version']);
            self::assertSame([], $original['definition']['financial_actions']);
            self::assertSame(3, $f->p->ledger->load($f->award)['version']);
            $facts = array_replace($exchange->responseFacts(), ['received_on' => '2027-01-06']);
            foreach (['matched' => 'accepted', 'corrected' => 'review_required'] as $outcome => $status) {
                $version = $exchange->f->ledger->load($file)['version'];
                $review = $exchange->service->reviewResponse(
                    $file,
                    $version,
                    $exchange->response($file, $outcome),
                    $facts,
                    'Fictional actual retained origination response.'
                );
                $exchange->service->confirm(
                    $file,
                    $version,
                    $review['input'],
                    'Fictional actual retained origination response.',
                    new EntityId($review['operation_id']),
                    $review['review_token']
                );
                self::assertSame($status, $exchange->service->show($file)['status']);
            }
            $before = $this->snapshot($f);
            $this->refuses(fn() => $f->review(), \Domain\Shared\Exception\ConcurrentModificationException::class);
            self::assertSame($before, $this->snapshot($f));
        } finally {
            $exchange->close();
        }
    }

    public function testASyntheticReceiptCannotUseAnAuthorizationAsARealPellDisbursement(): void
    {
        $f = $this->fixture();
        $s = $f->p->f->sap->sap->aid->g->sis;
        $action = EntityId::generate();
        $receipt = new PellReceipt(['award_id' => $f->award->value,
            'event_id' => $f->p->ledger->load($f->award)['history'][0]['event_id'], 'action_id' => $action->value,
            'source_id' => $f->p->caseId->value, 'account_id' => $f->account->value,
            'minor' => 5000, 'currency' => 'USD',
            'counterpart' => array_intersect_key(
                $s->ledgerControl()->records->account($f->counterpart->value),
                array_flip(['id', 'code', 'title'])
            ), 'posted_on' => '2027-01-06']);
        $before = $this->snapshot($f);
        $this->refuses(fn() => $s->transactions->run(function () use ($s, $f, $receipt, $action): void {
            $account = $s->accounts->get(new AccountId($f->account->value));
            $account->post(
                $receipt->operation(),
                \Domain\Finance\Enum\EntryType::Payment,
                new \Domain\Finance\ValueObject\Money(5000, 'USD'),
                $s->access->actor,
                source: $receipt->accountSource()
            );
            $s->accounts->save($account, $s->financialCommands()->context(
                $s->access->actor,
                $action,
                'Fictional invalid receipt source.'
            ));
        }), \Domain\Shared\EventSourcing\CorruptHistoryException::class);
        self::assertSame($before, $this->snapshot($f));
        self::assertSame('{"pell_receipt":"[protected]"}', json_encode($receipt, JSON_THROW_ON_ERROR));
        $this->refuses(fn() => serialize($receipt), \LogicException::class);
    }
}
