<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Payments\Service\SettlementLedger;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlSettlementRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\JournalAllocationFixture;

final class GrossJournalAllocationTest extends TestCase
{
    private function fixture(
        array $amounts = [700, -200],
        array $items = ['a' => 700, 'b' => -200],
    ): JournalAllocationFixture {
        require_once dirname(__DIR__) . '/Support/JournalAllocationFixture.php';
        return new JournalAllocationFixture(items: $items, journalAmounts: $amounts);
    }

    private function links(JournalAllocationFixture $f): \Domain\Payments\Service\ProcessorJournalLinks
    {
        $s = $f->f->g->sis;
        return (new SettlementLedger(
            new SqlSettlementRepository($s->sql),
            \EventStoreFixture::history($s->connection->queryBuilder())
        ))->links();
    }

    private function remaining(array $summary, EntityId $account): array
    {
        $debit = $credit = 0;
        foreach ($summary['remaining'] as $line) {
            if ($line['account_id'] === $account->value) {
                $debit += max(0, $line['minor']);
                $credit += max(0, -$line['minor']);
            }
        }
        return ['debit' => $debit, 'credit' => $credit];
    }

    public static function orders(): iterable
    {
        yield 'cost first' => ['a', 'b'];
        yield 'credit first' => ['b', 'a'];
    }

    #[DataProvider('orders')]
    public function testOpposingRecordedLinesCanBeAllocatedInEitherOrderWithoutRepostingMoney(
        string $first,
        string $second,
    ): void {
        $f = $this->fixture();
        $beforeMoney = $f->money();
        $sql = $f->f->g->sis->sql;
        $events = $sql->rows('sis_history_events');
        $initial = $this->links($f)->summary($f->journal);
        self::assertFalse($initial['complete']);
        self::assertSame(['debit' => 700, 'credit' => 200], $this->remaining($initial, $f->f->expense));
        self::assertSame(['debit' => 200, 'credit' => 700], $this->remaining($initial, $f->f->g->bank));
        $a = $f->save($first);
        $one = $f->f->service->show(new EntityId($a['id']));
        self::assertFalse($one['journal_allocations']['complete']);
        self::assertSame(
            $first === 'a' ? ['debit' => 0, 'credit' => 200] : ['debit' => 700, 'credit' => 0],
            $this->remaining($one['journal_allocations'], $f->f->expense)
        );
        $b = $f->save($second);
        $both = $f->f->service->show(new EntityId($b['id']));
        self::assertTrue($both['journal_allocations']['complete']);
        self::assertCount(2, $both['journal_allocations']['allocations']);
        self::assertTrue($f->f->service->show(new EntityId($a['id']))['existing_journal_current']);
        self::assertSame($beforeMoney, $f->money());
        foreach ($events as $event) {
            self::assertContains($event, $sql->rows('sis_history_events'));
        }
    }

    public function testAZeroNetJournalRemainsIncompleteUntilBothRecordedSidesAreAllocated(): void
    {
        $f = $this->fixture([200, -200], ['a' => 200, 'b' => -200]);
        self::assertFalse($this->links($f)->summary($f->journal)['complete']);
        $a = $f->save();
        self::assertFalse($f->f->service->show(new EntityId($a['id']))['journal_allocations']['complete']);
        $b = $f->save('b');
        self::assertTrue($f->f->service->show(new EntityId($b['id']))['journal_allocations']['complete']);
    }

    public static function refusals(): iterable
    {
        yield 'debit capacity' => [[700, -200], ['a' => 701, 'b' => -200], 'a'];
        yield 'credit capacity' => [[700, -200], ['a' => 700, 'b' => -201], 'b'];
        yield 'net-only cost' => [[500], ['a' => 700, 'b' => -200], 'a'];
        yield 'net-only credit' => [[500], ['a' => 700, 'b' => -200], 'b'];
    }

    #[DataProvider('refusals')]
    public function testAClaimCannotBorrowCapacityFromTheOtherSideOrAnUnrecordedGrossAmount(
        array $amounts,
        array $items,
        string $item,
    ): void {
        $f = $this->fixture($amounts, $items);
        $before = $f->f->g->sis->sql->rows('sis_history_events');
        try {
            $f->review($item);
            self::fail('An unrecorded debit or credit capacity was claimed.');
        } catch (\InvalidArgumentException) {
            self::assertSame($before, $f->f->g->sis->sql->rows('sis_history_events'));
        }
    }

    public function testReleaseRestoresOnlyTheOriginalSideAndAnEarlierRetryCannotReclaimIt(): void
    {
        $f = $this->fixture();
        $review = $f->review();
        $a = $f->f->service->confirm($review['review_token']);
        $b = $f->save('b');
        $money = $f->money();
        $f->unlink($a);
        $after = $f->f->g->sis->sql->rows('sis_history_events');
        $summary = $f->f->service->show(new EntityId($b['id']))['journal_allocations'];
        self::assertSame(['debit' => 700, 'credit' => 0], $this->remaining($summary, $f->f->expense));
        self::assertSame($a, $f->f->service->confirm($review['review_token']));
        self::assertSame($after, $f->f->g->sis->sql->rows('sis_history_events'));
        $f->save();
        self::assertTrue($f->f->service->show(new EntityId($b['id']))['journal_allocations']['complete']);
        self::assertSame($money, $f->money());
    }

    public function testAReviewCannotConsumeAnUpdatedOpposingAllocationCycle(): void
    {
        $f = $this->fixture();
        $review = $f->review();
        $f->save('b');
        $before = $f->f->g->sis->sql->rows('sis_history_events');
        try {
            $f->f->service->confirm($review['review_token']);
            self::fail('An earlier review consumed a changed journal cycle.');
        } catch (ConcurrentModificationException) {
            self::assertSame($before, $f->f->g->sis->sql->rows('sis_history_events'));
        }
    }

    public function testSingleSidedSummaryKeepsPreviouslyCapturedCertificationMeaning(): void
    {
        $f = $this->fixture([500], ['a' => 500]);
        $remaining = [['account_id' => $f->f->expense->value, 'minor' => 500],
            ['account_id' => $f->f->g->bank->value, 'minor' => -500]];
        usort($remaining, static fn(array $a, array $b): int => strcmp($a['account_id'], $b['account_id']));
        $expected = ['complete' => false, 'remaining' => $remaining, 'version' => 0, 'allocations' => []];
        self::assertSame(LedgerSchema::hash($expected), LedgerSchema::hash($this->links($f)->summary($f->journal)));
    }

    public function testWholeStatementCertificationRequiresTheOpposingCreditEvenOutsideThisPayout(): void
    {
        require_once dirname(__DIR__) . '/Support/StatementCertificationFixture.php';
        $c = new \Tests\Support\StatementCertificationFixture(false);
        $f = $c->statement->f;
        $s = $f->g->sis;
        $journal = EntityId::generate();
        $money = static fn(int $minor) => new \Domain\Finance\ValueObject\Money($minor, 'USD');
        $f->g->ledger->post($journal, 'FICTIONAL.OPPOSING', new \DateTimeImmutable('2026-08-10'), [
            new \Domain\Finance\LedgerLine($f->expense, $money(345)),
            new \Domain\Finance\LedgerLine($f->expense, $money(-200)),
            new \Domain\Finance\LedgerLine($f->bank, $money(12000)),
            new \Domain\Finance\LedgerLine($f->g->bank, $money(-12345)),
            new \Domain\Finance\LedgerLine($f->g->bank, $money(200)),
        ], 'Fictional combined gross fee, credit and bank movement.');
        $f->provider->items[] = array_replace($f->source, [
            'kind' => 'payout', 'transaction_id' => 'txn_payout', 'source_id' => 'po_fictional',
            'gross_minor' => -12000, 'fee_minor' => 0, 'net_minor' => -12000,
            'payment_id' => null, 'intent' => null, 'payout_id' => 'po_fictional', 'payout_minor' => 12000,
        ]);
        $f->provider->items[] = array_replace($f->source, [
            'kind' => 'provider_fee', 'transaction_id' => 'txn_gross_credit', 'source_id' => null,
            'gross_minor' => 200, 'fee_minor' => 0, 'net_minor' => 200, 'payment_id' => null, 'intent' => null,
        ]);
        $before = array_map($s->sql->rows(...), ['sis_journals', 'sis_account_entries', 'sis_account_balances']);
        $save = function (string $kind, string $reference) use ($f, $journal): array {
            $r = $f->service->inspect($f->g->connection, $kind, $reference);
            $r = $f->service->reviewAssociation($r['source_token'], array_replace($f->input(), [
                'unrecorded' => false, 'existing_confirmed' => true, 'allocate' => true,
            ]), 'Fictional verified gross journal allocation.', $journal);
            return $f->service->confirm($r['review_token']);
        };
        $save('transaction', 'txn_fictional');
        $save('payout', 'po_fictional');
        try {
            $c->save();
            self::fail('Unallocated credit capacity supplied a complete statement certification.');
        } catch (\InvalidArgumentException) {
            self::assertTrue(true);
        }
        $credit = $save('transaction', 'txn_gross_credit');
        $c->save();
        self::assertTrue($c->service->show($c->id)['source_current']);
        $r = $f->service->reviewCorrection(
            new EntityId($credit['id']),
            1,
            '2026-08-10',
            'Fictional removal of only the opposing credit allocation.'
        );
        $f->service->confirm($r['review_token']);
        self::assertFalse($c->service->show($c->id)['source_current']);
        self::assertSame($before, array_map(
            $s->sql->rows(...),
            ['sis_journals', 'sis_account_entries', 'sis_account_balances']
        ));
    }

    public static function failedChanges(): iterable
    {
        foreach (['claim', 'release'] as $phase) {
            foreach (['audit', 'authority'] as $failure) {
                yield $phase . '-' . $failure => [$phase, $failure];
            }
        }
    }

    #[DataProvider('failedChanges')]
    public function testFinalFailurePreservesBothOpposingCapacitiesAndAllEarlierFacts(
        string $phase,
        string $failure,
    ): void {
        $f = $this->fixture();
        $a = $f->save();
        if ($phase === 'release') {
            $b = $f->save('b');
            $r = $f->f->service->reviewCorrection(
                new EntityId($b['id']),
                1,
                '2026-08-10',
                'Fictional verified release before final failure.'
            );
        } else {
            $r = $f->review('b');
        }
        $s = $f->f->g->sis;
        $tables = ['sis_history_events', 'sis_history_streams', 'sis_history_operations',
            'sis_processor_settlements', 'sis_journals', 'sis_account_entries', 'sis_account_balances',
            'sis_access_user_permissions'];
        $before = array_map($s->sql->rows(...), $tables);
        $summary = $this->links($f)->summary($f->journal);
        $audit = $this->createStub(\Domain\Audit\Repository\AuditTrail::class);
        $triggered = false;
        $audit->method('record')->willReturnCallback(function () use ($f, $s, $failure, &$triggered): void {
            $triggered = true;
            if ($failure === 'audit') {
                throw new \RuntimeException('Fictional required audit failure.');
            }
            $duty = $s->sql->one('sis_access_permissions', ['name' => 'sis:payments:reconcile']);
            $f->f->g->roles->assign(
                \Domain\Access\Enum\GrantKind::UserPermission,
                $s->access->actor,
                new EntityId($duty['id']),
                false
            );
        });
        try {
            $f->f->make($audit)->confirm($r['review_token']);
            self::fail('A failed final boundary accepted a gross allocation change.');
        } catch (\RuntimeException | \Domain\Shared\Exception\AccessDeniedException) {
            self::assertTrue($triggered);
            self::assertSame($before, array_map($s->sql->rows(...), $tables));
            self::assertSame($summary, $this->links($f)->summary($f->journal));
            self::assertTrue($f->f->service->show(new EntityId($a['id']))['existing_journal_current']);
        }
    }
}
