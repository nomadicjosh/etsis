<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Finance\Enum\EntryType;
use Domain\Finance\Service\LedgerService;
use Domain\Finance\Service\OpeningPositionService;
use Domain\Finance\ValueObject\AccountId;
use Domain\Finance\ValueObject\Money;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use SisFixture;

final class OpeningPositionTest extends TestCase
{
    private ?\Tests\Support\WorkflowRecoveryFixture $native = null;

    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
    }

    protected function tearDown(): void
    {
        $this->native?->close();
    }

    private function fixture(): SisFixture
    {
        if (getenv('ETSIS_WORKFLOW_NATIVE_QUALIFICATION') !== '1') {
            return new SisFixture();
        }
        require_once dirname(__DIR__) . '/Support/WorkflowRecoveryFixture.php';
        $this->native = new \Tests\Support\WorkflowRecoveryFixture();
        return $this->native->sis;
    }

    private function service(SisFixture $s, ?\Domain\Audit\Repository\AuditTrail $audit = null): OpeningPositionService
    {
        return new OpeningPositionService(
            $s->ledgerControl(),
            $s->studentLedger(),
            $s->journalRepository(),
            \EventStoreFixture::history($s->connection->queryBuilder()),
            $s->transactions,
            $s->access,
            $s->financialCommands(),
            $audit ?? $s->audit,
            $s->clock,
            $s->dropCipher
        );
    }

    private function scenario(array $balances = [12500, -3000, 0]): array
    {
        $s = $this->fixture();
        $ledger = new LedgerService(
            $s->journalRepository(),
            $s->access,
            $s->transactions,
            $s->audit,
            $s->financialCommands(),
            $s->ledgerControl()
        );
        $revenue = $ledger->addAccount('REV', 'Fictional tuition', 'USD', 'income');
        $bank = $ledger->addAccount('BANK', 'Fictional cash', 'USD', 'asset');
        $counterpart = $ledger->addAccount('OPEN', 'Fictional opening clearing', 'USD', 'equity');
        $accounts = $operations = [];
        foreach ($balances as $minor) {
            $account = $s->finance()->open($s->student()->id, $s->term, 'USD');
            $id = $account->aggregateId();
            $accounts[] = $id;
            if ($minor !== 0) {
                $operation = EntityId::generate();
                $s->finance()->post(
                    $id,
                    $operation,
                    $minor < 0 ? EntryType::Payment : EntryType::Charge,
                    new Money(abs($minor), 'USD'),
                    $account->playhead(),
                    'Fictional earlier recorded position.'
                );
                $operations[] = $operation;
            }
        }
        $input = ['timezone' => 'America/Los_Angeles', 'receivable_code' => 'AR.USD',
            'receivable_title' => 'Student receivables', 'charge' => $revenue->value, 'payment' => $bank->value,
            'refund' => $bank->value, 'counterpart' => $counterpart->value, 'posted_on' => '2026-08-10',
            'period_label' => 'August 2026', 'starts_on' => '2026-08-01', 'ends_on' => '2026-08-31',
            'reference' => 'FICTIONAL.WORKSHEET', 'expected_accounts' => count($balances),
            'expected_debits' => (string) array_sum(array_filter($balances, static fn(int $n): bool => $n > 0)),
            'expected_credits' => (string) -array_sum(array_filter($balances, static fn(int $n): bool => $n < 0)),
            'source_reviewed' => true];
        return [$s, $this->service($s), $input, $accounts, $operations, $revenue, $bank, $ledger];
    }

    private function finish(SisFixture $s, OpeningPositionService $service): array
    {
        $review = $service->reviewPage('USD', 20, 'Review the fictional opening page.');
        $service->confirm($review['review_token']);
        $c = $s->ledgerControl()->book('USD')['definition']['conversion'];
        $scan = $s->studentLedger()->reconcile(new EntityId($c['period_id']));
        self::assertTrue($scan['done']);
        $activation = $service->reviewActivation(
            'USD',
            $scan['continuation'],
            'Activate the reconciled fictional positions.'
        );
        return [$activation, $service->confirm($activation['review_token']), $c['period_id']];
    }

    public function testPagedConversionPreservesOriginalFactsBalancesAndCreditPositions(): void
    {
        [$s, $service, $input, $accounts] = $this->scenario();
        $before = $s->sql->rows('sis_history_events');
        $balances = $s->sql->rows('sis_account_balances');
        $postings = $s->sql->rows('sis_account_entries');
        $start = $service->reviewStart('USD', $input, 'Begin independently reviewed fictional conversion.');
        self::assertSame('Begin independently reviewed fictional conversion.', $start['reason']);
        $accepted = $service->confirm($start['review_token']);
        self::assertSame($accepted, $service->confirm($start['review_token']));
        self::assertSame('pending', $s->ledgerControl()->book('USD')['definition']['conversion']['status']);
        $first = $service->reviewPage('USD', 1, 'Review the first fictional account.');
        self::assertCount(1, $first['rows']);
        self::assertArrayNotHasKey('entries', $first['rows'][0]);
        $result = $service->confirm($first['review_token']);
        self::assertSame($result, $service->confirm($first['review_token']));
        [$activation, $active, $period] = $this->finish($s, $service);
        self::assertSame('active', $s->ledgerControl()->book('USD')['definition']['conversion']['status']);
        self::assertSame(3, $active['accounts']);
        self::assertCount(3, $s->sql->rows('sis_gl_openings'));
        self::assertCount(2, $s->sql->rows('sis_journals'));
        self::assertSame($balances, $s->sql->rows('sis_account_balances'));
        self::assertSame($postings, $s->sql->rows('sis_account_entries'));
        foreach ($before as $row) {
            self::assertSame($row, $s->sql->one('sis_history_events', ['id' => $row['id']]));
        }
        self::assertSame('9500', $s->studentLedger()->reconcile(new EntityId($period))['ar_net_minor']);
        $s->clock->time = $s->clock->time->modify('+1 hour');
        self::assertSame($active, $service->confirm($activation['review_token']));
        self::assertSame($result, $service->confirm($first['review_token']));
        self::assertSame($accepted, $service->confirm($start['review_token']));
        self::assertSame(12500, $s->accounts->get($accounts[0])->balance()->minor);
    }

    public function testRecordedPositionsUseTheProtectedStudentAndTermForCurrentLabels(): void
    {
        [$s, $service, $input, $accounts] = $this->scenario([12500]);
        $review = $service->reviewStart('USD', $input, 'Begin independently reviewed fictional conversion.');
        $service->confirm($review['review_token']);
        $this->finish($s, $service);
        $page = $service->positions('USD');
        self::assertSame('USD', $page['currency']);
        self::assertNull($page['after']);
        self::assertSame((string) $accounts[0], $page['items'][0]['account_id']);
        $other = $s->student();
        $s->sql->update(
            'sis_student_accounts',
            ['student_id' => $other->id->value],
            ['id' => (string) $accounts[0]],
        );
        $this->expectException(CorruptHistoryException::class);
        $service->positions('USD');
    }

    public function testPendingCurrencyRejectsNewMoneyAndActivationRequiresCompleteReconciliation(): void
    {
        [$s, $service, $input, $accounts] = $this->scenario();
        $service->confirm($service->reviewStart(
            'USD',
            $input,
            'Begin a fictional controlled cutover.'
        )['review_token']);
        $before = $s->sql->rows('sis_history_events');
        try {
            $account = $s->accounts->get($accounts[0]);
            $s->finance()->post(
                $accounts[0],
                EntityId::generate(),
                EntryType::Charge,
                new Money(10, 'USD'),
                $account->playhead(),
                'Fictional conflicting transaction.'
            );
            self::fail('Pending conversion admitted a financial write.');
        } catch (\Domain\Finance\Exception\AccountingControlException $error) {
            self::assertSame(\Domain\Finance\Enum\AccountingControlIssue::ConversionPending, $error->issue);
        }
        self::assertSame($before, $s->sql->rows('sis_history_events'));
        try {
            $service->reviewActivation('USD', 'invalid', 'Premature fictional activation.');
            self::fail('Incomplete opening positions were activated.');
        } catch (\Domain\Finance\Exception\AccountingControlException) {
            self::assertSame($before, $s->sql->rows('sis_history_events'));
        }
        $this->finish($s, $service);
        $account = $s->accounts->get($accounts[0]);
        $s->finance()->post(
            $accounts[0],
            EntityId::generate(),
            EntryType::Payment,
            new Money(100, 'USD'),
            $account->playhead(),
            'Fictional ordinary payment after activation.'
        );
        self::assertSame(12400, $s->accounts->get($accounts[0])->balance()->minor);
    }

    public function testCorrectionsUseTheExplicitConversionBasisAfterFutureMappingChanges(): void
    {
        [$s, $service, $input, $accounts, $operations, $revenue, $bank, $ledger] = $this->scenario([1000]);
        $service->confirm($service->reviewStart(
            'USD',
            $input,
            'Begin reviewed fictional correction mapping.'
        )['review_token']);
        [, , $period] = $this->finish($s, $service);
        $newRevenue = $ledger->addAccount('LATER', 'Fictional future income', 'USD', 'income');
        $mapping = $s->studentLedger()->reviewMapping(
            'USD',
            'America/Los_Angeles',
            'AR.USD',
            'Student receivables',
            $newRevenue,
            $bank,
            $bank,
            [],
            [],
            'Publish a later fictional mapping.'
        );
        $s->studentLedger()->confirm($mapping['review_token']);
        $account = $s->accounts->get($accounts[0]);
        $replacement = EntityId::generate();
        $account->correct(
            $operations[0],
            $replacement,
            new Money(1500, 'USD'),
            $s->access->actor,
            hash('sha256', 'fictional correction'),
            null
        );
        $s->saveAccount($account);
        self::assertSame('1500', $s->studentLedger()->reconcile(new EntityId($period))['ar_net_minor']);
        $basis = $s->ledgerControl()->sourceBasis((string) $accounts[0], $replacement->value, 'USD');
        self::assertSame($revenue->value, $basis['counterpart_id']);
        self::assertSame(1500, $basis['minor']);
    }

    public function testOriginalRetriesStillRequireAllCurrentIndependentDuties(): void
    {
        [$s, $service, $input] = $this->scenario([0]);
        $review = $service->reviewStart('USD', $input, 'Begin a fictional zero-position conversion.');
        $service->confirm($review['review_token']);
        $s->access->staff = false;
        $s->access->grants = ['sis:finance:ledger', 'sis:finance:read'];
        $this->expectException(AccessDeniedException::class);
        $service->confirm($review['review_token']);
    }

    public function testSeparateDebitAndCreditTotalsRequireReasonedCorrectionBeforeActivation(): void
    {
        [$s, $service, $input] = $this->scenario([1000, -500]);
        $input['expected_debits'] = '900';
        $input['expected_credits'] = '400'; // Same net is deliberately insufficient.
        $service->confirm($service->reviewStart('USD', $input, 'Begin a fictional worksheet review.')['review_token']);
        $service->confirm($service->reviewPage('USD', 20, 'Confirm the actual fictional positions.')['review_token']);
        $c = $s->ledgerControl()->book('USD')['definition']['conversion'];
        $scan = $s->studentLedger()->reconcile(new EntityId($c['period_id']));
        try {
            $service->reviewActivation('USD', $scan['continuation'], 'Incorrect fictional gross totals.');
            self::fail('Equal net concealed mismatched gross source totals.');
        } catch (\Domain\Finance\Exception\AccountingControlException) {
            self::assertSame('pending', $s->ledgerControl()->book('USD')['definition']['conversion']['status']);
        }
        $events = $s->sql->rows('sis_history_events');
        $revised = $service->reviewTotals(
            'USD',
            '1000',
            '500',
            'FICTIONAL.CORRECTED',
            true,
            'Correct a fictional worksheet transcription error after independent review.'
        );
        $service->confirm($revised['review_token']);
        $activation = $service->reviewActivation(
            'USD',
            $scan['continuation'],
            'Activate the actual reconciled positions.'
        );
        $service->confirm($activation['review_token']);
        self::assertSame('active', $s->ledgerControl()->book('USD')['definition']['conversion']['status']);
        foreach ($events as $event) {
            self::assertSame($event, $s->sql->one('sis_history_events', ['id' => $event['id']]));
        }
        self::assertSame('FICTIONAL.WORKSHEET', $service->positions('USD')['items'][0]['reference']);
    }

    public function testMoreThanOnePageHasBoundedAccountAndJournalReconciliation(): void
    {
        [$s, $service, $input] = $this->scenario(array_fill(0, 25, 100));
        $service->confirm($service->reviewStart(
            'USD',
            $input,
            'Begin a fictional twenty-five-account cutover.'
        )['review_token']);
        $page = $service->reviewPage('USD', 20, 'Review the first bounded fictional page.');
        self::assertCount(20, $page['rows']);
        $service->confirm($page['review_token']);
        $page = $service->reviewPage('USD', 20, 'Review the final bounded fictional page.');
        self::assertCount(5, $page['rows']);
        $service->confirm($page['review_token']);
        $period = new EntityId($s->ledgerControl()->book('USD')['definition']['conversion']['period_id']);
        $scan = $s->studentLedger()->reconcile($period);
        self::assertFalse($scan['done']);
        self::assertCount(20, $scan['items']);
        try {
            $service->reviewActivation('USD', $scan['continuation'], 'An incomplete fictional reconciliation.');
            self::fail('A partial reconciliation activated the currency.');
        } catch (\Domain\Shared\Exception\ConcurrentModificationException) {
            self::assertSame('pending', $s->ledgerControl()->book('USD')['definition']['conversion']['status']);
        }
        $scan = $s->studentLedger()->reconcile($period, $scan['continuation']);
        self::assertTrue($scan['done']);
        self::assertSame(25, $scan['checked']);
        $activation = $service->reviewActivation(
            'USD',
            $scan['continuation'],
            'Activate all verified fictional positions.'
        );
        $service->confirm($activation['review_token']);
        $positions = $service->positions('USD');
        self::assertCount(20, $positions['items']);
        self::assertNotNull($positions['next_after']);
        self::assertCount(5, $service->positions('USD', $positions['next_after'])['items']);
        self::assertArrayNotHasKey('entries', $positions['items'][0]);
        self::assertArrayNotHasKey('source_event_id', $positions['items'][0]);
    }

    private function audit(\Closure $run): \Domain\Audit\Repository\AuditTrail
    {
        return new class ($run) implements \Domain\Audit\Repository\AuditTrail {
            public function __construct(private \Closure $run)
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

    public function testRequiredAuditFailureRollsBackEveryOpeningJournalReceiptAndCheckpoint(): void
    {
        [$s, $service, $input] = $this->scenario();
        $service->confirm($service->reviewStart('USD', $input, 'Begin a fictional atomic conversion.')['review_token']);
        $page = $service->reviewPage('USD', 20, 'Review a fictional all-or-nothing page.');
        $before = [];
        foreach (
            ['sis_history_events', 'sis_gl_openings', 'sis_journals', 'sis_gl_periods',
            'sis_gl_movements', 'sis_gl_books'] as $table
        ) {
            $before[$table] = $s->sql->rows($table);
        }
        $failing = $this->service($s, $this->audit(static function (): void {
            throw new \RuntimeException('Fictional mandatory audit failure.');
        }));
        try {
            $failing->confirm($page['review_token']);
            self::fail('The conversion ignored its required audit.');
        } catch (\RuntimeException $error) {
            self::assertSame('Fictional mandatory audit failure.', $error->getMessage());
        }
        foreach ($before as $table => $rows) {
            self::assertSame($rows, $s->sql->rows($table), $table);
        }
        $service->confirm($page['review_token']);
        self::assertCount(3, $s->sql->rows('sis_gl_openings'));
    }

    public function testLateSourceDriftDuringAuditRollsBackTheWholePage(): void
    {
        [$s, $service, $input, $accounts] = $this->scenario();
        $service->confirm($service->reviewStart(
            'USD',
            $input,
            'Begin a fictional source-fenced conversion.'
        )['review_token']);
        $page = $service->reviewPage('USD', 20, 'Review the fictional current positions.');
        $before = $s->sql->rows('sis_history_events');
        $failing = $this->service($s, $this->audit(static function () use ($s, $accounts): void {
            $s->sql->update('sis_account_balances', ['balance_minor' => 1], ['id' => (string) $accounts[0]]);
        }));
        try {
            $failing->confirm($page['review_token']);
            self::fail('An altered source survived the final fence.');
        } catch (\Domain\Shared\EventSourcing\CorruptHistoryException) {
            self::assertSame($before, $s->sql->rows('sis_history_events'));
            self::assertSame([], $s->sql->rows('sis_gl_openings'));
            self::assertSame([], $s->sql->rows('sis_journals'));
            $balance = $s->sql->one('sis_account_balances', ['id' => (string) $accounts[0]]);
            self::assertSame(12500, (int) $balance['balance_minor']);
        }
    }

    public function testCompetingPageReviewsAndExpiredOriginalRetriesKeepOneAcceptedResult(): void
    {
        [$s, $service, $input] = $this->scenario([1000]);
        $service->confirm($service->reviewStart('USD', $input, 'Begin a fictional retry case.')['review_token']);
        $first = $service->reviewPage('USD', 1, 'First fictional officer review.');
        $other = $service->reviewPage('USD', 1, 'Competing fictional officer review.');
        $result = $service->confirm($first['review_token']);
        try {
            $service->confirm($other['review_token']);
            self::fail('Two reviews converted the same account twice.');
        } catch (\Domain\Shared\Exception\ConcurrentModificationException) {
            self::assertCount(1, $s->sql->rows('sis_gl_openings'));
            self::assertCount(1, $s->sql->rows('sis_journals'));
        }
        $s->clock->time = $s->clock->time->modify('+1 day');
        self::assertSame($result, $service->confirm($first['review_token']));
    }

    public function testSourceTamperingCannotManufactureOpeningFacts(): void
    {
        [$s, $service, $input, $accounts] = $this->scenario([1000]);
        $service->confirm($service->reviewStart('USD', $input, 'Begin a fictional evidence check.')['review_token']);
        $s->sql->update('sis_account_balances', ['balance_minor' => 123], ['id' => (string) $accounts[0]]);
        $before = $s->sql->rows('sis_history_events');
        try {
            $service->reviewPage('USD', 20, 'An inconsistent fictional projection.');
            self::fail('An altered balance was adopted as history.');
        } catch (\Domain\Shared\EventSourcing\CorruptHistoryException) {
            self::assertSame($before, $s->sql->rows('sis_history_events'));
            self::assertSame([], $s->sql->rows('sis_gl_openings'));
        }
    }

    public function testExistingManualJournalsAndAnUnrelatedCurrencyStayIntact(): void
    {
        [$s, $service, $input, , , $revenue, $bank, $ledger] = $this->scenario([1000]);
        $original = $ledger->post(
            EntityId::generate(),
            'FICTIONAL.OLD',
            new \DateTimeImmutable('2026-08-01'),
            [new \Domain\Finance\LedgerLine($bank, new Money(200, 'USD')),
            new \Domain\Finance\LedgerLine($revenue, new Money(-200, 'USD'))],
            'Fictional pre-conversion manual journal.'
        );
        $oldRow = $s->sql->one('sis_journals', ['id' => (string) $original->aggregateId()]);
        $oldEvents = $s->sql->rows('sis_history_events');
        $eur = $s->finance()->open($s->student()->id, $s->term, 'EUR');
        $service->confirm($service->reviewStart(
            'USD',
            $input,
            'Begin the selected fictional currency only.'
        )['review_token']);
        $s->finance()->post(
            $eur->aggregateId(),
            EntityId::generate(),
            EntryType::Charge,
            new Money(500, 'EUR'),
            $eur->playhead(),
            'Fictional other-currency activity.'
        );
        $this->finish($s, $service);
        self::assertSame($oldRow, $s->sql->one('sis_journals', ['id' => (string) $original->aggregateId()]));
        foreach ($oldEvents as $event) {
            self::assertSame($event, $s->sql->one('sis_history_events', ['id' => $event['id']]));
        }
        self::assertSame(500, $s->accounts->get($eur->aggregateId())->balance()->minor);
    }

    public function testAllZeroPositionsActivateWithoutInventedMoneyJournals(): void
    {
        [$s, $service, $input] = $this->scenario([0, 0]);
        $review = $service->reviewStart('USD', $input, 'Review two fictional zero positions.');
        $service->confirm($review['review_token']);
        $this->finish($s, $service);
        self::assertCount(2, $s->sql->rows('sis_gl_openings'));
        self::assertSame([], $s->sql->rows('sis_journals'));
        self::assertSame('active', $s->ledgerControl()->book('USD')['definition']['conversion']['status']);
    }

    public function testUnjournaledCurrentRowsAreRefusedBeforeCurrencyIsPaused(): void
    {
        [$s, $service, $input, $accounts] = $this->scenario([0]);
        $row = $s->sql->one('sis_student_accounts', ['id' => (string) $accounts[0]]);
        $row['id'] = EntityId::generate()->value;
        $row['student_id'] = $s->student()->id->value;
        $s->sql->insert('sis_student_accounts', $row);
        $input['expected_accounts'] = 2;
        $before = $s->sql->rows('sis_history_events');
        try {
            $service->reviewStart('USD', $input, 'An unsupported fictional current-state import.');
            self::fail('An unjournaled row was accepted as an opening source.');
        } catch (\Domain\Shared\EventSourcing\CorruptHistoryException) {
            self::assertSame($before, $s->sql->rows('sis_history_events'));
            self::assertNull($s->ledgerControl()->book('USD'));
        }
    }

    public function testAnUnjournaledGlHeaderCannotBeSilentlyAdoptedDuringActivation(): void
    {
        [$s, $service, $input, , , $income, $bank, $ledger] = $this->scenario([0]);
        $original = $ledger->post(
            EntityId::generate(),
            'FICT.QUALIFIED',
            new \DateTimeImmutable('2026-08-01'),
            [
                new \Domain\Finance\LedgerLine($bank, new Money(100, 'USD')),
                new \Domain\Finance\LedgerLine($income, new Money(-100, 'USD')),
            ],
            'A genuine fictional journal.'
        );
        $row = $s->sql->one('sis_journals', ['id' => (string) $original->aggregateId()]);
        $row['id'] = EntityId::generate()->value;
        $row['reference'] = 'FICT.UNKNOWN';
        $s->sql->insert('sis_journals', $row);
        $before = $s->sql->rows('sis_history_events');
        try {
            $service->reviewStart('USD', $input, 'An unsupported fictional general-ledger row.');
            self::fail('An unjournaled GL header was silently adopted.');
        } catch (\Domain\Shared\EventSourcing\CorruptHistoryException) {
            self::assertNull($s->ledgerControl()->book('USD'));
            self::assertSame($before, $s->sql->rows('sis_history_events'));
        }
    }

    public function testRegistrationWithAChargeCannotPartiallyCommitDuringConversion(): void
    {
        [$s, $service, $input] = $this->scenario([0]);
        $student = $s->student();
        $section = $s->section(fee: 1000);
        $service->confirm($service->reviewStart('USD', $input, 'Begin a fictional currency cutover.')['review_token']);
        $before = $s->sql->rows('sis_history_events');
        $accounts = $s->sql->rows('sis_student_accounts');
        $seats = $s->sql->rows('sis_enrollments');
        try {
            $s->service->register($student->id, $section->id);
            self::fail('Registration partly committed against a frozen currency.');
        } catch (\Domain\Finance\Exception\AccountingControlException $error) {
            self::assertSame(\Domain\Finance\Enum\AccountingControlIssue::ConversionPending, $error->issue);
            self::assertSame($before, $s->sql->rows('sis_history_events'));
            self::assertSame($accounts, $s->sql->rows('sis_student_accounts'));
            self::assertSame($seats, $s->sql->rows('sis_enrollments'));
        }
    }

    public function testActualCaptureObservationsAreRetainedWhileMoneyWaitsForActivation(): void
    {
        [$s, $service, $input, $accounts, , , $bank] = $this->scenario([1000]);
        $payment = EntityId::generate()->value;
        $plan = ['payment_id' => $payment, 'session' => 'cs_fictional', 'intent' => 'pi_fictional',
            'authorized_minor' => 500, 'minor' => 500, 'currency' => 'USD', 'owner_id' => $s->access->actor->value,
            'receipt' => ['connection_id' => EntityId::generate()->value, 'version' => 1, 'provider' => 'stripe',
                'merchant' => 'acct_FICTIONAL', 'live' => false, 'asset' => ['id' => $bank->value,
                    'code' => 'BANK', 'title' => 'Fictional cash', 'currency' => 'USD', 'kind' => 'asset']]];
        $account = $s->accounts->get($accounts[0]);
        $account->reserveCapture($plan);
        $s->saveAccount($account);
        $start = $service->reviewStart('USD', $input, 'Begin fictional conversion with pending capture.');
        $service->confirm($start['review_token']);
        $account = $s->accounts->get($accounts[0]);
        $account->captureProgress(['payment_id' => $payment, 'state' => 'received', 'received_minor' => 500]);
        $s->saveAccount($account);
        self::assertSame('received', $s->accounts->get($accounts[0])->captures()[$payment]['state']);
        $before = $s->sql->rows('sis_history_events');
        $account = $s->accounts->get($accounts[0]);
        $account->captureProgress(['payment_id' => $payment, 'state' => 'paid', 'received_minor' => 500]);
        try {
            $s->saveAccount($account);
            self::fail('Received funds posted before activation.');
        } catch (\Domain\Finance\Exception\AccountingControlException) {
            self::assertSame($before, $s->sql->rows('sis_history_events'));
        }
        $this->finish($s, $service);
        $account = $s->accounts->get($accounts[0]);
        $account->captureProgress(['payment_id' => $payment, 'state' => 'paid', 'received_minor' => 500]);
        $s->saveAccount($account);
        self::assertSame(500, $s->accounts->get($accounts[0])->balance()->minor);
    }

    public function testAnExplicitEarlierGatewayAssetSurvivesTheNewPaymentDefault(): void
    {
        [$s, $service, $input, $accounts, , , $bank, $ledger] = $this->scenario([1000]);
        $clearing = $ledger->addAccount('OLD.CLEAR', 'Fictional retained clearing', 'USD', 'asset');
        $receipt = new \Domain\Finance\ValueObject\GatewayReceipt([
            'connection_id' => EntityId::generate()->value, 'version' => 1, 'provider' => 'stripe',
            'merchant' => 'acct_FICTIONAL', 'live' => false,
            'asset' => ['id' => $clearing->value, 'code' => 'OLD.CLEAR', 'title' => 'Fictional retained clearing',
                'currency' => 'USD', 'kind' => 'asset'],
        ]);
        $payment = EntityId::generate();
        $account = $s->accounts->get($accounts[0]);
        $account->post(
            $payment,
            EntryType::Payment,
            new Money(200, 'USD'),
            $s->access->actor,
            gatewayReceipt: $receipt
        );
        $s->saveAccount($account);
        $input['expected_debits'] = '800';
        $review = $service->reviewStart('USD', $input, 'Preserve a fictional earlier receipt assignment.');
        $service->confirm($review['review_token']);
        [, , $period] = $this->finish($s, $service);
        $basis = $s->ledgerControl()->sourceBasis((string) $accounts[0], $payment->value, 'USD');
        self::assertSame($clearing->value, $basis['counterpart_id']);
        self::assertNotSame($bank->value, $basis['counterpart_id']);
        $account = $s->accounts->get($accounts[0]);
        $account->reverse($payment, $s->access->actor);
        $s->saveAccount($account);
        self::assertSame('1000', $s->studentLedger()->reconcile(new EntityId($period))['ar_net_minor']);
    }

    public function testEarlierCorrectionAndCreditLineageSurvivesConversionAndLaterReversal(): void
    {
        [$s, $service, $input, $accounts, $operations] = $this->scenario([1000]);
        $replacement = EntityId::generate();
        $account = $s->accounts->get($accounts[0]);
        $account->correct(
            $operations[0],
            $replacement,
            new Money(1500, 'USD'),
            $s->access->actor,
            hash('sha256', 'fictional earlier correction'),
            null
        );
        $s->saveAccount($account);
        $account = $s->accounts->get($accounts[0]);
        $account->creditCharge(
            $replacement,
            EntityId::generate(),
            new Money(200, 'USD'),
            $s->access->actor,
            hash('sha256', 'fictional earlier credit')
        );
        $s->saveAccount($account);
        $input['expected_debits'] = '1300';
        $service->confirm($service->reviewStart(
            'USD',
            $input,
            'Preserve actual fictional correction and credit lineage.'
        )['review_token']);
        [, , $period] = $this->finish($s, $service);
        $account = $s->accounts->get($accounts[0]);
        $account->reverse($replacement, $s->access->actor);
        $s->saveAccount($account);
        self::assertSame('0', $s->studentLedger()->reconcile(new EntityId($period))['ar_net_minor']);
        self::assertSame(0, $s->accounts->get($accounts[0])->balance()->minor);
    }

    public function testConfirmationReadBackReturnsTheAcceptedStepWithoutRecording(): void
    {
        [$s, $service, $input] = $this->scenario();
        $start = $service->reviewStart('USD', $input, 'Begin a fictional read-back review.');
        try {
            $service->confirmed($start['review_token']);
            self::fail('An unrecorded opening step must not read back.');
        } catch (\Domain\Shared\Exception\RecordNotFoundException) {
        }
        $accepted = $service->confirm($start['review_token']);
        $events = $s->sql->rows('sis_history_events');
        self::assertSame($accepted, $service->confirmed($start['review_token']));
        self::assertSame($events, $s->sql->rows('sis_history_events'));
    }
}
