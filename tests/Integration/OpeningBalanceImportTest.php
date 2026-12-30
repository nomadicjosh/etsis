<?php

declare(strict_types=1);

namespace Tests\Integration;

use DateTimeImmutable;
use Domain\Finance\Enum\EntryType;
use Domain\Finance\Enum\PaymentMethod;
use Domain\Finance\Event\AccountEntryWasPosted;
use Domain\Finance\StudentAccount;
use Domain\Finance\ValueObject\AccountId;
use Domain\Finance\ValueObject\Money;
use Domain\Finance\ValueObject\PaymentDetails;
use Domain\Import\Event\ImportedOpeningBalanceWasCorrected;
use Domain\Import\Event\ImportedOpeningBalanceWasRejected;
use Domain\Import\Event\ImportedOpeningBalanceWasVerified;
use Domain\Import\Event\OpeningBalanceWasImported;
use Domain\Import\ImportedOpeningBalanceRecord;
use Domain\Import\Service\OpeningBalanceImportService;
use Domain\Import\ValueObject\ImportedOpeningBalanceRecordId;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use PHPUnit\Framework\TestCase;
use SisFixture;
use Tests\Support\MessyLegacyExport;

final class OpeningBalanceImportTest extends TestCase
{
    private const string REASON = 'Fictional move of opening balances from the older system';
    private const array CLEAN = ['owed with a dollar sign', 'credit balance in parentheses', 'zero balance',
        'decimal comma'];

    /** @return array{0:SisFixture,1:EntityId,2:EntityId} */
    private function fixture(): array
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
        require_once dirname(__DIR__) . '/Support/MessyLegacyExport.php';
        $f = new SisFixture();
        foreach (['2025FA' => ['2025-08-20', '2025-12-19'], '2027SP' => ['2027-01-15', '2027-05-10']] as $code => $d) {
            $f->sql->insert('sis_terms', ['id' => EntityId::generate()->value, 'code' => $code,
                'starts_on' => $d[0], 'ends_on' => $d[1], 'add_drop_ends_on' => $d[0]]);
        }
        $students = $f->studentImports();
        $request = ['source' => 'Legacy-SIS', 'csv' => MessyLegacyExport::students(',', true, [
            'clean active, trailing spaces, lower-case codes', 'withdrawn with end term', 'inactive',
        ]), 'mapping' => MessyLegacyExport::STUDENT_MAPPING, 'delimiter' => ',', 'reason' => self::REASON,
            'mode' => 'add', 'choices' => []];
        $preview = $students->preview($request);
        $students->commit($request + ['job_id' => EntityId::generate()->value], $preview['review_token']);
        foreach (['L-1001', 'L-1002'] as $external) {
            $record = $f->sql->one('sis_student_imports', ['external_id' => $external]);
            $f->importedStudentReview()->verify(new EntityId($record['id']), 1, self::REASON);
        }
        $first = new EntityId($f->sql->one('sis_student_imports', ['external_id' => 'L-1001'])['student_id']);
        $second = new EntityId($f->sql->one('sis_student_imports', ['external_id' => 'L-1002'])['student_id']);
        $f->clock->time = new DateTimeImmutable('2026-12-29T10:00:00-07:00');
        return [$f, $first, $second];
    }

    private function request(
        ?array $labels,
        string $owed = '1309.75',
        string $credit = '250.00',
        string $mode = 'add',
        bool $verify = false,
        array $extra = [],
    ): array {
        return array_replace(['source' => 'Legacy-SIS', 'csv' => MessyLegacyExport::openingBalances($labels),
            'mapping' => MessyLegacyExport::OPENING_BALANCE_MAPPING, 'delimiter' => ',', 'reason' => self::REASON,
            'mode' => $mode, 'verify' => $verify, 'choices' => [], 'currency' => 'USD',
            'worksheet' => 'WS-2026-12 Bursar cutover', 'counterpart' => '', 'total_owed' => $owed,
            'total_credit' => $credit], $extra);
    }

    private function confirm(OpeningBalanceImportService $service, array $request, ?EntityId $job = null): array
    {
        $preview = $service->preview($request);
        self::assertTrue($preview['ready'], json_encode([$preview['plan'], $preview['totals']]));
        return $service->commit(
            $request + ['job_id' => ($job ?? EntityId::generate())->value],
            $preview['review_token']
        );
    }

    private function stream(SisFixture $f, string $id): array
    {
        $stream = new StreamReference(new ImportedOpeningBalanceRecordId($id), ImportedOpeningBalanceRecord::STREAM);
        return array_map(static fn($stored) => $stored->event, $f->historyStore()->page($stream)->events);
    }

    private function record(SisFixture $f, string $external): array
    {
        return $f->sql->one('sis_opening_balance_imports', ['external_id' => $external]);
    }

    public function testMessyExportReviewShowsEveryProblemAndRecordsNothing(): void
    {
        [$f] = $this->fixture();
        $events = $f->sql->rows('sis_history_events');
        $preview = $f->openingBalanceImports()->preview($this->request(null));
        $actions = [];
        foreach ($preview['plan'] as $item) {
            $actions[$item['external_id']] = $item['action'];
        }
        self::assertSame('create', $actions['B-2']);
        self::assertSame(-25000, $preview['plan'][1]['facts']['amount_minor']);
        self::assertSame('create', $actions['B-3']);
        self::assertSame('create', $actions['B-4']);
        self::assertSame(7525, $preview['plan'][3]['facts']['amount_minor']);
        self::assertSame('invalid', $actions['B-5']);
        self::assertStringContainsString('thousands separators', $preview['plan'][4]['message']);
        self::assertSame('conflict', $actions['B-6']);
        self::assertSame('conflict', $actions['B-7']);
        self::assertStringContainsString('Verify the imported student first', $preview['plan'][6]['message']);
        self::assertSame('conflict', $actions['B-8']);
        self::assertSame('conflict', $actions['b-8']);
        self::assertSame('conflict', $actions['B-9']);
        self::assertStringContainsString('future', $preview['plan'][9]['message']);
        self::assertSame('invalid', $actions['B-10']);
        self::assertSame('conflict', $actions['B-11']);
        // B-1 and B-12 name the same student and term: the file is corrected first.
        self::assertSame('conflict', $actions['B-1']);
        self::assertSame('conflict', $actions['B-12']);
        self::assertSame('invalid', $actions['B-13']);
        self::assertSame('invalid', $actions['B-14']);
        self::assertFalse($preview['ready']);
        self::assertNull($preview['review_token']);
        self::assertSame($events, $f->sql->rows('sis_history_events'));
        self::assertSame([], $f->sql->rows('sis_opening_balance_imports'));
    }

    public function testWorksheetTotalsMustMatchTheFileExactly(): void
    {
        [$f] = $this->fixture();
        $service = $f->openingBalanceImports();
        // Equal net totals do not prove the two populations agree.
        $wrong = $service->preview($this->request(self::CLEAN, '1310.75', '251.00'));
        self::assertFalse($wrong['ready']);
        self::assertFalse($wrong['totals']['matches']);
        self::assertSame(130975, $wrong['totals']['owed_minor']);
        self::assertSame(25000, $wrong['totals']['credit_minor']);
        $right = $service->preview($this->request(self::CLEAN));
        self::assertTrue($right['ready']);
        self::assertTrue($right['totals']['matches']);
        $this->expectException(ValidationException::class);
        $service->preview($this->request(self::CLEAN, '1,309.75'));
    }

    public function testImportedBalancesAreOnNoAccountUntilVerifiedThenPostOnceAsBroughtForward(): void
    {
        [$f, $first, $second] = $this->fixture();
        $accounts = $f->sql->rows('sis_student_accounts');
        $result = $this->confirm($f->openingBalanceImports(), $this->request(self::CLEAN));
        self::assertSame(['imported' => 4, 'linked' => 0, 'skipped' => 0, 'omitted' => 0], $result);
        self::assertSame(['unverified'], array_values(array_unique(array_column(
            $f->sql->rows('sis_opening_balance_imports'),
            'state'
        ))));
        // Nothing is on any student account, statement, report or 1098-T before verification.
        self::assertSame($accounts, $f->sql->rows('sis_student_accounts'));
        $owed = $this->record($f, 'B-1');
        $events = $this->stream($f, $owed['id']);
        self::assertCount(1, $events);
        self::assertInstanceOf(OpeningBalanceWasImported::class, $events[0]);
        self::assertSame('legacy-sis', $events[0]->payload()['source']);
        self::assertSame(123450, $events[0]->payload()['facts']['amount_minor']);
        self::assertSame('2026-12-15', $events[0]->payload()['facts']['as_of']);

        $review = $f->importedOpeningBalanceReview();
        $view = $review->student($first);
        self::assertCount(2, $view['items']);
        self::assertSame(['USD' => 123450], $view['pending']);
        $review->verifyStudent($first, null, 2, self::REASON);
        $owed = $this->record($f, 'B-1');
        self::assertSame('verified', $owed['state']);
        $account = $f->accounts->get(new AccountId($owed['account_id']));
        self::assertSame(123450, $account->balance()->minor);
        self::assertCount(1, $account->entries());
        $entry = $account->entries()[0];
        self::assertSame('charge', $entry['type']);
        self::assertTrue($entry['balance_forward']);
        self::assertSame('Balance brought forward', $entry['charge_source_label']);
        self::assertSame('legacy-sis', $entry['balance_forward_source']);
        self::assertSame('B-1', $entry['balance_forward_record']);
        self::assertArrayNotHasKey('charge_source', $entry);
        // The student statement says only that a balance was brought forward.
        $statement = new \ReflectionMethod(\Domain\Portal\Service\CampusService::class, 'statementEntry')
            ->invoke(null, $entry);
        self::assertTrue($statement['balance_forward']);
        self::assertSame('Balance brought forward', $statement['charge_source_label']);
        self::assertStringNotContainsString('legacy-sis', json_encode($statement));
        self::assertStringNotContainsString('B-1', json_encode($statement));
        self::assertStringNotContainsString($owed['id'], json_encode($statement));
        $posted = $f->historyStore()->page(new StreamReference(new AccountId($owed['account_id']), 'student_account'))
            ->events;
        self::assertCount(2, $posted);
        self::assertInstanceOf(AccountEntryWasPosted::class, $posted[1]->event);
        self::assertArrayNotHasKey('staff_recorded', $posted[1]->event->metadata());
        self::assertSame($owed['id'], $posted[1]->event->metadata()['balance_forward']['record_id']);
        self::assertSame($f->access->actor->value, $posted[1]->context->actor?->value);
        $verified = $this->stream($f, $owed['id'])[1];
        self::assertInstanceOf(ImportedOpeningBalanceWasVerified::class, $verified);
        self::assertSame((string) $verified->eventId(), $posted[1]->event->metadata()['balance_forward']['event_id']);
        // A zero balance is verified as a fact with nothing posted.
        $zero = $this->record($f, 'B-3');
        self::assertSame('verified', $zero['state']);
        self::assertNull($zero['account_id']);

        // A credit balance is a payment-type credit marked as brought forward, never a receipt.
        $review->verifyStudent($second, null, 2, self::REASON);
        $credit = $f->accounts->get(new AccountId($this->record($f, 'B-2')['account_id']));
        self::assertSame(-25000, $credit->balance()->minor);
        self::assertSame('payment', $credit->entries()[0]['type']);
        self::assertSame(PaymentMethod::BalanceForward, $credit->paymentDetails(
            new EntityId($credit->entries()[0]['operation_id'])
        )?->method);
        $row = $f->sql->one('sis_account_entries', ['operation_id' => $credit->entries()[0]['operation_id']]);
        self::assertSame('balance_forward', $row['payment_method']);

        // 1098-T figures ignore balances brought forward: not qualified charges and not money received.
        $calculator = new \Domain\Finance\Service\TaxForm1098TCalculator(new \DateTimeZone('America/Denver'));
        $rows = array_map(static fn(array $e): array => $e + ['term_code' => '2026FA', 'term_starts_on' => '2026-08-20',
            'corrects_operation_id' => null, 'source_operation_id' => null], $f->sql->fetch(
                'SELECT operation_id, account_id, type, amount_minor, currency, recorded_at, reversed, reversed_at, ' .
                'payment_method, charge_source FROM sis_account_entries',
                [],
                10,
            ));
        $figures = $calculator->calculate(2026, $rows, []);
        self::assertSame(['not_counted'], array_values(array_unique(array_column($figures['lines'], 'kind'))));
        self::assertSame(0, $figures['summary']['qualified_billed_through']);
        self::assertSame(0, $figures['summary']['paid_through']);
        self::assertFalse($figures['reportable']);
    }

    public function testVerifyAsImportedPostsPassingRowsAndHoldsAPossibleDuplicate(): void
    {
        [$f, $first] = $this->fixture();
        $this->confirm($f->openingBalanceImports(), $this->request(['owed with a dollar sign'], '1234.50', '0'));
        $csv = "balID,stuID,termCode,currency,balance,asOf,memo\r\nB-20,L-1001,2026FA,USD,10.00,2026-12-15,\r\n" .
        "B-21,L-1002,2027SP,USD,5.00,2026-12-15,\r\n";
        $request = ['csv' => $csv] + $this->request(null, '15.00', '0', verify: true);
        $preview = $f->openingBalanceImports()->preview($request);
        self::assertTrue($preview['plan'][0]['hold']);
        self::assertStringContainsString('already has an imported opening balance', $preview['plan'][0]['message']);
        $this->confirm($f->openingBalanceImports(), $request);
        self::assertSame('unverified', $this->record($f, 'B-20')['state']);
        self::assertSame('verified', $this->record($f, 'B-21')['state']);
        $events = $this->stream($f, $this->record($f, 'B-21')['id']);
        self::assertCount(2, $events);
        self::assertSame(self::REASON, $f->historyStore()->page(new StreamReference(
            new ImportedOpeningBalanceRecordId($this->record($f, 'B-21')['id']),
            ImportedOpeningBalanceRecord::STREAM,
        ))->events[1]->context->reason);
        self::assertSame('unverified', $this->record($f, 'B-1')['state']);
        self::assertNotNull($first);
    }

    public function testBulkVerifyAndRejectKeepTheRow(): void
    {
        [$f] = $this->fixture();
        $job = EntityId::generate();
        $this->confirm($f->openingBalanceImports(), $this->request(self::CLEAN), $job);
        $review = $f->importedOpeningBalanceReview();
        $page = $review->page('unverified', $job);
        self::assertSame(2, $page['job_students']);
        $reject = $this->record($f, 'B-4');
        $review->reject(new EntityId($reject['id']), 1, 'Fictional: paid before cutover');
        self::assertInstanceOf(ImportedOpeningBalanceWasRejected::class, $this->stream($f, $reject['id'])[1]);
        try {
            $review->verifyJob($job, 1, self::REASON);
            self::fail('A changed student count verifies nothing.');
        } catch (ConcurrentModificationException) {
        }
        self::assertSame(
            ['students' => 2, 'verified' => 3, 'remaining' => 0],
            $review->verifyJob($job, 2, self::REASON),
        );
        self::assertSame('rejected', $this->record($f, 'B-4')['state']);
        self::assertNull($this->record($f, 'B-4')['account_id']);
    }

    public function testUpdateModeCorrectsUnverifiedRowsAndRefusesVerifiedOnes(): void
    {
        [$f, $first] = $this->fixture();
        $this->confirm($f->openingBalanceImports(), $this->request(self::CLEAN));
        $csv = str_replace('$1234.50', '1200.00', MessyLegacyExport::openingBalances(self::CLEAN));
        $update = ['csv' => $csv] + $this->request(null, '1275.25', '250.00', 'update');
        $preview = $f->openingBalanceImports()->preview($update);
        self::assertSame('update', $preview['plan'][0]['action']);
        self::assertSame('skip', $preview['plan'][1]['action']);
        $this->confirm($f->openingBalanceImports(), $update);
        $record = $this->record($f, 'B-1');
        self::assertSame(120000, (int) $record['amount_minor']);
        $events = $this->stream($f, $record['id']);
        self::assertInstanceOf(ImportedOpeningBalanceWasCorrected::class, $events[1]);
        self::assertSame(123450, $events[1]->payload()['before']['amount_minor']);
        $f->importedOpeningBalanceReview()->verifyStudent($first, null, 2, self::REASON);
        $again = ['csv' => str_replace('1200.00', '1100.00', $csv)]
        + $this->request(null, '1175.25', '250.00', 'update');
        $refused = $f->openingBalanceImports()->preview($again);
        self::assertSame('conflict', $refused['plan'][0]['action']);
        self::assertStringContainsString('Reverse or credit it', $refused['plan'][0]['message']);
    }

    public function testActiveAccountingNeedsAnOpeningAccountAndPostsItsJournal(): void
    {
        [$f, $first] = $this->fixture();
        $ledger = new \Domain\Finance\Service\LedgerService(
            $f->journalRepository(),
            $f->access,
            $f->transactions,
            $f->audit,
            $f->financialCommands(),
            $f->ledgerControl(),
        );
        $income = $ledger->addAccount('REV', 'Fictional revenue', 'USD', 'income');
        $cash = $ledger->addAccount('CASH', 'Fictional cash', 'USD', 'asset');
        $equity = $ledger->addAccount('OBE', 'Fictional opening balance equity', 'USD', 'equity');
        $service = $f->studentLedger();
        $review = $service->reviewMapping(
            'USD',
            'America/Denver',
            'AR',
            'Fictional receivable',
            $income,
            $cash,
            $cash,
            [],
            [],
            'Approve fictional accounting mapping.'
        );
        $service->confirm($review['review_token']);
        $review = $service->reviewPeriod(
            'USD',
            'Fictional December',
            '2026-12-01',
            '2026-12-31',
            'Open fictional accounting period.'
        );
        $service->confirm($review['review_token']);
        try {
            $f->openingBalanceImports()->preview($this->request(['owed with a dollar sign'], '1234.50', '0'));
            self::fail('Active accounting needs the opening balance account.');
        } catch (ValidationException $error) {
            self::assertSame('counterpart', $error->errors[0]['field']);
        }
        try {
            $f->openingBalanceImports()->preview($this->request(
                ['owed with a dollar sign'],
                '1234.50',
                '0',
                extra: ['counterpart' => 'REV']
            ));
            self::fail('An income account is not an opening balance account.');
        } catch (ValidationException) {
        }
        $this->confirm($f->openingBalanceImports(), $this->request(
            ['owed with a dollar sign'],
            '1234.50',
            '0',
            verify: true,
            extra: ['counterpart' => 'obe']
        ));
        $record = $this->record($f, 'B-1');
        self::assertSame($equity->value, $record['counterpart_id']);
        self::assertSame('verified', $record['state']);
        $journals = $f->sql->fetch('SELECT id, reference FROM sis_journals WHERE reference LIKE ?', ['SA.%'], 10);
        self::assertCount(1, $journals);
        $posted = $f->historyStore()->page(new StreamReference(
            new \Domain\Finance\ValueObject\JournalId($journals[0]['id']),
            'journal',
        ))->events[0]->event;
        $byAccount = [];
        foreach ($posted->payload()['lines'] as $line) {
            $byAccount[$line['account_id']] = ($byAccount[$line['account_id']] ?? 0) + $line['minor'];
        }
        // The receivable is debited and the opening balance account credited; no earlier charge is recreated.
        self::assertSame(-123450, $byAccount[$equity->value] ?? null);
        self::assertSame([123450], array_values(array_filter($byAccount, static fn(int $v): bool => $v > 0)));
        self::assertNotNull($first);
    }

    public function testBalancesVerifiedBeforeAccountingJoinTheOpeningConversionAndPauseWhileItRuns(): void
    {
        [$f] = $this->fixture();
        $this->confirm($f->openingBalanceImports(), $this->request(self::CLEAN, verify: true));
        $ledger = new \Domain\Finance\Service\LedgerService(
            $f->journalRepository(),
            $f->access,
            $f->transactions,
            $f->audit,
            $f->financialCommands(),
            $f->ledgerControl(),
        );
        $revenue = $ledger->addAccount('REV', 'Fictional tuition', 'USD', 'income');
        $bank = $ledger->addAccount('BANK', 'Fictional cash', 'USD', 'asset');
        $open = $ledger->addAccount('OPEN', 'Fictional opening clearing', 'USD', 'equity');
        $service = new \Domain\Finance\Service\OpeningPositionService(
            $f->ledgerControl(),
            $f->studentLedger(),
            $f->journalRepository(),
            \EventStoreFixture::history($f->connection->queryBuilder()),
            $f->transactions,
            $f->access,
            $f->financialCommands(),
            $f->audit,
            $f->clock,
            $f->dropCipher,
        );
        $service->confirm($service->reviewStart('USD', ['timezone' => 'America/Denver', 'receivable_code' => 'AR.USD',
            'receivable_title' => 'Student receivables', 'charge' => $revenue->value, 'payment' => $bank->value,
            'refund' => $bank->value, 'counterpart' => $open->value, 'posted_on' => '2026-12-29',
            'period_label' => 'December 2026', 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-31',
            'reference' => 'FICTIONAL.WORKSHEET', 'expected_accounts' => 3, 'expected_debits' => '130975',
            'expected_credits' => '25000', 'source_reviewed' => true], 'Begin a fictional cutover.')['review_token']);
        try {
            $f->openingBalanceImports()->preview(['csv' => "balID,stuID,termCode,currency,balance,asOf,memo\r\n" .
                "B-30,L-1002,2027SP,USD,5.00,2026-12-15,\r\n"] + $this->request(null, '5.00', '0'));
            self::fail('A currency paused for conversion takes no new opening balances.');
        } catch (ValidationException $error) {
            self::assertSame('currency', $error->errors[0]['field']);
        }
        $review = $service->reviewPage('USD', 20, 'Review the fictional opening page.');
        $service->confirm($review['review_token']);
        $c = $f->ledgerControl()->book('USD')['definition']['conversion'];
        $scan = $f->studentLedger()->reconcile(new EntityId($c['period_id']));
        self::assertTrue($scan['done']);
        $activation = $service->reviewActivation('USD', $scan['continuation'], 'Activate fictional positions.');
        $service->confirm($activation['review_token']);
        self::assertSame('active', $f->ledgerControl()->book('USD')['definition']['conversion']['status']);
    }

    public function testReplayRebuildsTheAccountAndRecordFromTheirEvents(): void
    {
        [$f, $first] = $this->fixture();
        $this->confirm($f->openingBalanceImports(), $this->request(self::CLEAN, verify: true));
        $record = $this->record($f, 'B-1');
        $root = new \Domain\Import\Service\ImportedOpeningBalanceLedger($f->historyStore(), $f->clock)
            ->load(new EntityId($record['id']));
        self::assertSame('verified', $root->state());
        self::assertSame($record['operation_id'], $root->operation());
        $stored = $f->historyStore()->page(new StreamReference(new AccountId($record['account_id']), 'student_account'))
            ->events;
        $replayed = StudentAccount::reconstituteFromEventStream(new \Codefy\Domain\EventSourcing\EventStream(
            new AccountId($record['account_id']),
            array_map(static fn($s) => $s->event, $stored),
        ));
        self::assertSame(123450, $replayed->balance()->minor);
        $projected = $f->sql->one('sis_account_balances', ['id' => $record['account_id']]);
        self::assertSame(123450, (int) $projected['balance_minor']);
        new \Infrastructure\Projection\SqlAccountEntryProjection($f->sql)->verify(
            $replayed,
            array_map(static fn($s) => $s->event, $stored),
        );
        self::assertNotNull($first);
    }

    public function testQueuedImportVerifiesInServerBatchesAndResubmittingChangesNothing(): void
    {
        [$f] = $this->fixture();
        require_once dirname(__DIR__) . '/Support/ImportRecoveryServices.php';
        require_once dirname(__DIR__) . '/Support/PhotoFixture.php';
        $services = new \Tests\Support\ImportRecoveryServices($f);
        $services->prepare();
        $roles = new \Infrastructure\Persistence\Repository\SqlAccessRepository($f->sql);
        foreach (['sis:student:read', 'sis:finance:read', 'sis:finance:post'] as $name) {
            $permission = $f->sql->one('sis_access_permissions', ['name' => $name]);
            $roles->assign(
                \Domain\Access\Enum\GrantKind::UserPermission,
                $f->access->actor,
                new EntityId($permission['id']),
                true,
            );
        }
        $csv = MessyLegacyExport::BOM . implode(',', MessyLegacyExport::OPENING_BALANCE_HEADERS) . "\r\n";
        for ($i = 1; $i <= 27; $i++) {
            $term = sprintf('Q%02d', intdiv($i + 1, 2));
            if ($i % 2 === 1) {
                $f->sql->insert('sis_terms', ['id' => EntityId::generate()->value, 'code' => $term,
                    'starts_on' => '2024-01-01', 'ends_on' => '2024-05-01', 'add_drop_ends_on' => '2024-01-10']);
            }
            $csv .= sprintf("Q-%d,%s,%s,USD,1.00,2026-12-15,\r\n", $i, $i % 2 === 1 ? 'L-1001' : 'L-1002', $term);
        }
        // The controller stores the request as staff sent it; every server batch normalizes it again.
        $request = ['csv' => $csv] + $this->request(null, '27.00', '0', verify: true);
        $queue = $services->queue();
        $review = $queue->stage(OpeningBalanceImportService::TARGET, $request, $f->openingBalanceImports()
            ->preview($request));
        self::assertSame([], $f->sql->rows('sis_opening_balance_imports'));
        self::assertSame('queued', $queue->submit($review['review_token'])['state']);
        $worker = $services->worker();
        self::assertSame('processed', $worker->runOne());
        self::assertCount(25, $f->sql->rows('sis_opening_balance_imports', ['state' => 'verified']));
        self::assertSame('completed', $worker->runOne());
        self::assertCount(27, $f->sql->rows('sis_opening_balance_imports', ['state' => 'verified']));
        self::assertSame(27, $queue->status(new EntityId($review['job_id']))['imported']);
        $events = count($f->sql->rows('sis_history_events'));
        self::assertSame('completed', $queue->submit($review['review_token'])['state']);
        self::assertSame('idle', $worker->runOne());
        self::assertCount($events, $f->sql->rows('sis_history_events'));
        self::assertSame([$review['job_id']], array_values(array_unique(array_column(
            $f->sql->rows('sis_opening_balance_imports'),
            'job_id',
        ))));
    }

    public function testPermissionsAndStaffReceiptsCannotClaimBroughtForward(): void
    {
        [$f, $first] = $this->fixture();
        $f->access->staff = false;
        $f->access->grants = ['sis:import:manage', 'sis:student:read'];
        try {
            $f->openingBalanceImports()->preview($this->request(self::CLEAN));
            self::fail('Importing balances needs finance read.');
        } catch (AccessDeniedException) {
        }
        $f->access->grants[] = 'sis:finance:read';
        self::assertTrue($f->openingBalanceImports()->preview($this->request(self::CLEAN))['ready']);
        try {
            $f->openingBalanceImports()->preview($this->request(self::CLEAN, verify: true));
            self::fail('Verifying while importing needs the posting duty.');
        } catch (AccessDeniedException) {
        }
        $account = StudentAccount::open(new AccountId(), $first, new EntityId(
            $f->sql->one('sis_terms', ['code' => '2025FA'])['id']
        ), 'USD');
        $this->expectException(\DomainException::class);
        $account->post(
            EntityId::generate(),
            EntryType::Payment,
            new Money(500, 'USD'),
            $f->access->actor,
            staffRecorded: true,
            paymentDetails: new PaymentDetails(PaymentMethod::BalanceForward),
        );
    }
}
