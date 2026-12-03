<?php

declare(strict_types=1);

namespace Tests\Integration;

use DateTimeImmutable;
use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\LedgerLine;
use Domain\Finance\Service\GeneralLedgerReportService;
use Domain\Finance\Service\LedgerService;
use Domain\Finance\ValueObject\JournalId;
use Domain\Finance\ValueObject\Money;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlGeneralLedgerSource;
use Infrastructure\Persistence\Repository\SqlLedgerControlRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SisFixture;

final class GeneralLedgerReportTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/SisFixture.php';
    }

    private function ledger(SisFixture $s): LedgerService
    {
        return new LedgerService(
            $s->journalRepository(),
            $s->access,
            $s->transactions,
            $s->audit,
            $s->financialCommands(),
            $s->ledgerControl(),
        );
    }

    private function report(SisFixture $s, ?AuditTrail $audit = null): GeneralLedgerReportService
    {
        return new GeneralLedgerReportService(
            new SqlGeneralLedgerSource($s->sql, \EventStoreFixture::history($s->connection->queryBuilder())),
            new SqlLedgerControlRepository($s->sql),
            $s->access,
            $s->transactions,
            $audit ?? $s->audit,
            $s->dropCipher,
            $s->clock,
        );
    }

    private function post(
        SisFixture $s,
        string $reference = 'TEST.1',
        string $currency = 'USD',
        string $date = '2026-08-10',
        int $minor = 12345,
        ?array $accounts = null,
    ): array {
        $ledger = $this->ledger($s);
        $accounts ??= [
            $ledger->addAccount('D.' . $reference, 'Fictional debit <script>', $currency),
            $ledger->addAccount('C.' . $reference, 'Fictional credit', $currency),
        ];
        $id = $ledger->post(
            EntityId::generate(),
            $reference,
            new DateTimeImmutable($date),
            [new LedgerLine($accounts[0], new Money($minor, $currency)),
                new LedgerLine($accounts[1], new Money(-$minor, $currency))],
            'Record fictional activity.',
        );
        return [$id->aggregateId(), $accounts];
    }

    public function testInclusivePostingDatesKeepCurrenciesSeparateAndRetainReversalDecisions(): void
    {
        $s = new SisFixture();
        [$id, $accounts] = $this->post($s, date: '2026-08-01');
        $this->post($s, 'TEST.2', date: '2026-08-31', minor: 500, accounts: $accounts);
        $this->post($s, 'EXCLUDED', date: '2026-09-01', minor: 900, accounts: $accounts);
        $this->post($s, 'JPY.1', 'JPY', minor: 999);
        $s->clock->time = $s->clock->time->modify('+1 day');
        $this->ledger($s)->reverse($id, 1, 'Reverse fictional journal.');
        $before = $s->sql->rows('sis_history_events');
        $service = $this->report($s);
        $summary = $service->summary('USD', '2026-08-01', '2026-08-31');
        self::assertSame(['minor' => '25190', 'decimal' => '251.90'], $summary['debits']);
        self::assertSame($summary['debits'], $summary['credits']);
        self::assertSame(2, $summary['total_items']);
        $byId = array_column($summary['items'], null, 'id');
        self::assertSame('500', $byId[$accounts[0]->value]['net']['minor']);
        self::assertSame('-500', $byId[$accounts[1]->value]['net']['minor']);
        $detail = $service->detail($summary['report_token'], $accounts[0]);
        self::assertSame(['posting', 'reversal', 'posting'], array_column($detail['items'], 'movement'));
        self::assertSame(['2026-08-01', '2026-08-01', '2026-08-31'], array_column($detail['items'], 'posted_on'));
        self::assertNotSame($detail['items'][0]['recorded_at'], $detail['items'][1]['recorded_at']);
        self::assertSame((string) $id, $detail['items'][1]['journal_id']);
        self::assertSame('12345', $detail['items'][1]['credits']['minor']);
        self::assertSame($before, $s->sql->rows('sis_history_events'));
        self::assertSame('999', $service->summary('JPY', '2026-08-01', '2026-08-31')['debits']['decimal']);
        self::assertStringNotContainsString('actor_id', json_encode($detail, JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('reason', json_encode($detail, JSON_THROW_ON_ERROR));
    }

    public function testTotalsExceedingOneJournalLimitStayExactAndUnknownPrecisionIsExplicit(): void
    {
        $s = new SisFixture();
        [, $accounts] = $this->post($s, minor: Money::MAX_MINOR);
        $this->post($s, 'TEST.2', minor: Money::MAX_MINOR, accounts: $accounts);
        $service = $this->report($s);
        self::assertSame(
            ['minor' => '4000000000', 'decimal' => '40000000.00'],
            $service->summary('USD', '2026-08-10', '2026-08-10')['debits']
        );
        $this->post($s, 'KWD.1', 'KWD', minor: 12345);
        self::assertSame('12.345', $service->summary('KWD', '2026-08-10', '2026-08-10')['debits']['decimal']);
        $this->post($s, 'ZZZ.1', 'ZZZ', minor: 12345);
        self::assertSame(
            ['minor' => '12345', 'decimal' => null],
            $service->summary('ZZZ', '2026-08-10', '2026-08-10')['debits']
        );
    }

    public function testBothDutiesAreRequiredEvenForAnEmptyReport(): void
    {
        $s = new SisFixture();
        $s->access->staff = false;
        $before = $s->sql->rows('sis_audit');
        foreach ([[], ['sis:finance:ledger'], ['sis:finance:read']] as $grants) {
            $s->access->grants = $grants;
            try {
                $this->report($s)->summary('USD', '2026-08-01', '2026-08-31');
                self::fail('A report omitted an independent current duty.');
            } catch (AccessDeniedException) {
                self::assertSame($before, $s->sql->rows('sis_audit'));
            }
        }
        $s->access->grants = ['sis:finance:ledger', 'sis:finance:read'];
        $result = $this->report($s)->summary('USD', '2026-08-01', '2026-08-31');
        self::assertSame([], $result['items']);
        self::assertSame('0', $result['debits']['minor']);
    }

    public static function damagedRouting(): array
    {
        return [
            'date moved out of range' => ['sis_journals', ['posted_on' => '2040-01-01']],
            'currency moved out of selection' => ['sis_journals', ['currency' => 'JPY']],
            'renamed reference' => ['sis_journals', ['reference' => 'HIDDEN']],
            'missing route' => ['sis_journals', null],
            'misrouted head' => ['sis_history_streams', ['stream_type' => 'billing_rule']],
            'missing chart account' => ['sis_ledger_accounts', null],
            'chart currency drift' => ['sis_ledger_accounts', ['currency' => 'JPY']],
        ];
    }

    #[DataProvider('damagedRouting')]
    public function testDamagedDiscoveryCannotReturnPartialTotals(string $table, ?array $change): void
    {
        $s = new SisFixture();
        [$id, $accounts] = $this->post($s);
        $key = $table === 'sis_history_streams' ? ['aggregate_id' => (string) $id]
        : ['id' => $table === 'sis_ledger_accounts' ? $accounts[0]->value : (string) $id];
        if ($change === null) {
            $column = array_key_first($key);
            $s->sql->execute('DELETE FROM ' . $s->sql->quote($table) . ' WHERE '
                . $s->sql->quote($column) . ' = ?', array_values($key));
        } else {
            $s->sql->update($table, $change, $key);
        }
        $this->expectException(CorruptHistoryException::class);
        $this->report($s)->summary('USD', '2026-08-01', '2026-08-31');
    }

    public function testContinuationCannotMixNewPostingsReversalsOrChartLabels(): void
    {
        $s = new SisFixture();
        [$id, $accounts] = $this->post($s);
        $service = $this->report($s);
        foreach (['posting', 'reversal', 'label'] as $change) {
            $snapshot = $service->summary('USD', '2026-08-01', '2026-08-31');
            if ($change === 'posting') {
                $this->post($s, 'TEST.2', accounts: $accounts);
            } elseif ($change === 'reversal') {
                $this->ledger($s)->reverse($id, 1, 'Fictional reversal.');
            } else {
                $s->sql->update(
                    'sis_ledger_accounts',
                    ['title' => 'Changed current chart label'],
                    ['id' => $accounts[0]->value]
                );
            }
            try {
                $service->detail($snapshot['report_token'], $accounts[0]);
                self::fail('Changed sources were mixed with an earlier report.');
            } catch (ConcurrentModificationException) {
                self::assertTrue(true);
            }
        }
    }

    public function testReportTokensAreBoundToActorFiltersAndTime(): void
    {
        $s = new SisFixture();
        [, $accounts] = $this->post($s);
        $service = $this->report($s);
        $token = $service->summary('USD', '2026-08-01', '2026-08-31')['report_token'];
        $actor = $s->access->actor;
        foreach (['filters', 'actor', 'expired', 'future', 'tampered'] as $kind) {
            try {
                if ($kind === 'filters') {
                    $service->summary('JPY', '2026-08-01', '2026-08-31', $token);
                } else {
                    $s->access->actor = $kind === 'actor' ? EntityId::generate() : $actor;
                    $s->clock->time = new DateTimeImmutable(match ($kind) {
                        'expired' => '2026-08-10T10:16:00-07:00',
                        'future' => '2026-08-10T09:59:00-07:00',
                        default => '2026-08-10T10:00:00-07:00',
                    });
                    $service->detail($kind === 'tampered' ? $token . 'x' : $token, $accounts[0]);
                }
                self::fail('An invalid report token was accepted.');
            } catch (ConcurrentModificationException) {
                self::assertTrue(true);
            }
        }
    }

    public function testSummaryAndDetailPaginationRetainExactWholeRangeTotals(): void
    {
        $s = new SisFixture();
        $ledger = $this->ledger($s);
        $bank = $ledger->addAccount('BANK', 'Fictional common bank', 'USD');
        for ($i = 1; $i <= 21; $i++) {
            $income = $ledger->addAccount('INCOME.' . $i, 'Fictional income', 'USD');
            $this->post($s, 'TEST.' . $i, minor: 1, accounts: [$bank, $income]);
        }
        $service = $this->report($s);
        $first = $service->summary('USD', '2026-08-01', '2026-08-31');
        self::assertCount(20, $first['items']);
        self::assertSame(22, $first['total_items']);
        $last = $service->summary('USD', '2026-08-01', '2026-08-31', $first['report_token'], 20);
        self::assertCount(2, $last['items']);
        self::assertNull($last['next_offset']);
        self::assertSame($first['debits'], $last['debits']);
        self::assertCount(22, array_unique(array_column([...$first['items'], ...$last['items']], 'id')));
        $detail = $service->detail($first['report_token'], $bank);
        self::assertCount(20, $detail['items']);
        self::assertSame('21', $detail['account']['net']['minor']);
        $last = $service->detail($detail['report_token'], $bank, 20);
        self::assertCount(1, $last['items']);
        self::assertNull($last['next_offset']);
    }

    public function testOversizedInventoryReturnsNoPartialReport(): void
    {
        $s = new SisFixture();
        for ($i = 0; $i <= 1000; $i++) {
            $s->sql->insert('sis_journals', ['id' => EntityId::generate()->value,
                'reference' => 'LIMIT.' . $i, 'currency' => 'USD', 'posted_on' => '2026-08-10']);
        }
        $this->expectException(HistoryReadLimitException::class);
        $this->report($s)->summary('USD', '2026-08-01', '2026-08-31');
    }

    private function audit(SisFixture $s, \Closure $after): AuditTrail
    {
        return new class ($s, $after) implements AuditTrail {
            public function __construct(private SisFixture $s, private \Closure $after)
            {
            }
            public function record(EntityId $actor, string $action, EntityId $subject): void
            {
                $this->s->audit->record($actor, $action, $subject);
                ($this->after)();
            }
            public function forSubject(EntityId $subject): array
            {
                return $this->s->audit->forSubject($subject);
            }
        };
    }

    public function testAuditTimePostingInvalidatesReportAndRollsBackBothWrites(): void
    {
        $s = new SisFixture();
        [, $accounts] = $this->post($s);
        $beforeEvents = $s->sql->rows('sis_history_events');
        $beforeAudit = $s->sql->rows('sis_audit');
        $audit = $this->audit($s, fn() => $this->post($s, 'LATE', accounts: $accounts));
        try {
            $this->report($s, $audit)->summary('USD', '2026-08-01', '2026-08-31');
            self::fail('The report returned a stale source.');
        } catch (ConcurrentModificationException) {
            self::assertSame($beforeEvents, $s->sql->rows('sis_history_events'));
            self::assertSame($beforeAudit, $s->sql->rows('sis_audit'));
            self::assertCount(1, $s->sql->rows('sis_journals'));
        }
    }

    public function testAuditTimeDutyLossAndActorSwitchSuppressFinancialData(): void
    {
        foreach (['duties', 'actor'] as $kind) {
            $s = new SisFixture();
            $this->post($s);
            $before = $s->sql->rows('sis_audit');
            $audit = $this->audit($s, static function () use ($s, $kind): void {
                if ($kind === 'actor') {
                    $s->access->actor = EntityId::generate();
                } else {
                    $s->access->staff = false;
                    $s->access->grants = ['sis:finance:ledger'];
                }
            });
            try {
                $this->report($s, $audit)->summary('USD', '2026-08-01', '2026-08-31');
                self::fail('Changed current access returned financial data.');
            } catch (AccessDeniedException) {
                self::assertSame($before, $s->sql->rows('sis_audit'));
            }
        }
    }
}
