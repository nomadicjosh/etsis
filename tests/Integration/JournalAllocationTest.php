<?php

declare(strict_types=1);

namespace Tests\Integration;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Payments\Service\SettlementLedger;
use Domain\Payments\Service\StatementAccountingSources;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlSettlementRepository;
use PHPUnit\Framework\TestCase;
use Tests\Support\JournalAllocationFixture;

final class JournalAllocationTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__) . '/Support/JournalAllocationFixture.php';
    }

    public function testTwoItemsShareExactJournalCapacityWithoutPostingAnyMoreMoney(): void
    {
        $f = new JournalAllocationFixture();
        $money = $f->money();
        $a = $f->save();
        $first = $f->f->service->show(new EntityId($a['id']));
        self::assertFalse($first['journal_allocations']['complete']);
        self::assertCount(1, $first['journal_allocations']['allocations']);
        $remaining = array_column($first['journal_allocations']['remaining'], 'minor', 'account_id');
        self::assertSame(300, $remaining[$f->f->expense->value]);
        self::assertSame(-300, $remaining[$f->f->g->bank->value]);
        $b = $f->save('b');
        $second = $f->f->service->show(new EntityId($b['id']));
        self::assertSame(2, $second['definition']['existing_journal']['link_version']);
        self::assertTrue($second['journal_allocations']['complete']);
        self::assertTrue($f->f->service->show(new EntityId($a['id']))['existing_journal_current']);
        self::assertCount(2, $second['journal_allocations']['allocations']);
        self::assertSame($money, $f->money());
    }

    public function testUnlinkReleasesOnlyItsOwnAmountsAndAnotherItemRemainsCurrent(): void
    {
        $f = new JournalAllocationFixture();
        $a = $f->save();
        $b = $f->save('b');
        $money = $f->money();
        $f->unlink($a);
        $other = $f->f->service->show(new EntityId($b['id']));
        self::assertTrue($other['existing_journal_current']);
        self::assertFalse($other['journal_allocations']['complete']);
        self::assertCount(1, $other['journal_allocations']['allocations']);
        $again = $f->save();
        $record = $f->f->service->show(new EntityId($again['id']));
        self::assertSame(4, $record['definition']['existing_journal']['link_version']);
        self::assertCount(3, $record['history']);
        self::assertTrue($record['journal_allocations']['complete']);
        self::assertSame($money, $f->money());
    }

    public function testAllocationsRequireExplicitChoiceAndCannotExceedSignedRemainingAmounts(): void
    {
        $f = new JournalAllocationFixture();
        try {
            $f->review(allocate: false);
            self::fail('Partial association was accepted without choosing allocation.');
        } catch (\InvalidArgumentException) {
            self::assertTrue(true);
        }
        $f->save();
        $f->save('b');
        $before = $f->f->g->sis->sql->rows('sis_history_events');
        try {
            $f->review('c');
            self::fail('Full journal capacity was allocated again.');
        } catch (\InvalidArgumentException) {
            self::assertSame($before, $f->f->g->sis->sql->rows('sis_history_events'));
        }
    }

    public function testStaleCompetingReviewsAndOriginalRetriesRetainExactAcceptedDecisions(): void
    {
        $f = new JournalAllocationFixture();
        $a = $f->review();
        $b = $f->review('b');
        $saved = $f->f->service->confirm($a['review_token']);
        try {
            $f->f->service->confirm($b['review_token']);
            self::fail('A competing review ignored the journal allocation head.');
        } catch (ConcurrentModificationException) {
            self::assertTrue(true);
        }
        $f->save('b');
        $f->unlink($saved);
        $before = $f->f->g->sis->sql->rows('sis_history_events');
        $calls = $f->f->provider->calls;
        $f->f->g->sis->clock->time = $f->f->g->sis->clock->time->modify('+1 hour');
        self::assertSame($saved, $f->f->service->confirm($a['review_token']));
        self::assertSame($calls, $f->f->provider->calls);
        self::assertSame($before, $f->f->g->sis->sql->rows('sis_history_events'));
    }

    public function testWholeStatementSourcesRequireCompleteAllocationAndPinTheSharedCycle(): void
    {
        $f = new JournalAllocationFixture();
        $a = $f->save();
        $s = $f->f->g->sis;
        $history = \EventStoreFixture::history($s->connection->queryBuilder());
        $ledger = new SettlementLedger(new SqlSettlementRepository($s->sql), $history);
        $sources = new StatementAccountingSources($ledger, $history);
        $source = $ledger->load(new EntityId($a['id']))['definition']['source'];
        $payout = ['provider' => 'stripe', 'merchant' => 'acct_fictional', 'live' => false];
        $row = $source + ['type' => 'stripe_fee', 'converted' => false];
        self::assertSame('different', StatementAccountingSources::match($ledger, $row, $payout)['state']);
        $b = $f->save('b');
        $capture = $sources->capture($row, $payout, false, StatementAccountingSources::budget());
        self::assertSame(2, $capture['allocation_state']['version']);
        $f->unlink($b);
        self::assertSame('different', StatementAccountingSources::match($ledger, $row, $payout)['state']);
        $f->save('b');
        $later = $sources->capture($row, $payout, false, StatementAccountingSources::budget());
        self::assertNotSame($capture['allocation_state'], $later['allocation_state']);
        self::assertSame($capture['definition_hash'], $later['definition_hash']);
    }

    public function testFinalAuditFailureRollsBackAllocationAndSettlementTogether(): void
    {
        $f = new JournalAllocationFixture();
        $review = $f->review();
        $before = $f->f->g->sis->sql->rows('sis_history_events');
        $audit = $this->createStub(\Domain\Audit\Repository\AuditTrail::class);
        $audit->method('record')->willThrowException(new \RuntimeException('Fictional required audit failure.'));
        try {
            $f->f->make($audit)->confirm($review['review_token']);
            self::fail('Allocation survived a failed required audit.');
        } catch (\RuntimeException) {
            self::assertSame($before, $f->f->g->sis->sql->rows('sis_history_events'));
            self::assertSame([], $f->f->g->sis->sql->rows('sis_processor_settlements'));
        }
    }

    public function testEarlierExclusiveFactsRemainReadableAndCanBeReleasedBeforeNewAllocations(): void
    {
        require_once dirname(__DIR__) . '/Support/JournalAssociationFixture.php';
        $f = new \Tests\Support\JournalAssociationFixture();
        $s = $f->f->g->sis;
        $review = $f->review();
        $d = $review['definition'];
        unset($d['existing_journal']['allocation']);
        $id = \Domain\Payments\ValueObject\SettlementSchema::id($d['source']);
        $history = \EventStoreFixture::history($s->connection->queryBuilder());
        $operation = EntityId::generate();
        $context = new \Domain\Shared\EventSourcing\EventContext(
            $s->access->actor,
            $s->clock->now(),
            $operation,
            reason: 'Fictional original exclusive decision.',
        );
        $definition = ['journal_id' => $f->journal->value,
            'journal_event_id' => $d['existing_journal']['event_id'], 'settlement_id' => $id->value, 'linked' => true];
        $stream = new \Domain\Shared\EventSourcing\StreamReference(
            new \Domain\Payments\ValueObject\ProcessorJournalLinkId($f->journal->value),
            'processor_journal_link',
        );
        $event = \Domain\Payments\Event\ProcessorJournalLinkWasRecorded::occur($stream->aggregateId, [
            'definition' => $definition, 'operation_id' => $operation->value,
            'intent' => LedgerSchema::hash([$definition, $context->reason]),
        ], ['__aggregate_type' => $stream->type])->withPlayhead(1);
        $s->transactions->run(function () use ($s, $history, $stream, $operation, $context, $event, $id, $d): void {
            $history->append($stream, \Domain\Shared\ValueObject\DerivedIdentity::from(
                $operation,
                'sis.processor_journal_link:' . $d['journal_id'],
            ), 0, $context, [$event]);
            (new SettlementLedger(new SqlSettlementRepository($s->sql), $history))->record($id, $d, 0, $context);
        });
        $before = $s->sql->rows('sis_history_events');
        $record = $f->f->service->show($id);
        self::assertTrue($record['existing_journal_current']);
        self::assertArrayNotHasKey('allocation', $record['definition']['existing_journal']);
        self::assertSame($before, $s->sql->rows('sis_history_events'));
        $unlink = $f->f->service->reviewCorrection($id, 1, '2026-08-10', 'Fictional release of original association.');
        $f->f->service->confirm($unlink['review_token']);
        $new = $f->save();
        $latest = $f->f->service->show(new EntityId($new['id']));
        self::assertArrayHasKey('allocation', $latest['definition']['existing_journal']);
        self::assertSame(3, $latest['definition']['existing_journal']['link_version']);
        self::assertSame($before, array_slice($s->sql->rows('sis_history_events'), 0, count($before)));
    }

    public function testMissingActiveCounterpartCannotMakeAJournalAppearFullyAccounted(): void
    {
        $f = new JournalAllocationFixture();
        $a = $f->save();
        $b = $f->save('b');
        $f->f->g->sis->sql->execute('DELETE FROM sis_processor_settlements WHERE id = ?', [$b['id']]);
        $this->expectException(\Domain\Shared\EventSourcing\CorruptHistoryException::class);
        $f->f->service->show(new EntityId($a['id']));
    }

    public function testCombinedFeeAndPayoutJournalFeedsActualWholeStatementCertificationAndReopening(): void
    {
        require_once dirname(__DIR__) . '/Support/StatementCertificationFixture.php';
        $c = new \Tests\Support\StatementCertificationFixture(false);
        $f = $c->statement->f;
        $s = $f->g->sis;
        $journal = EntityId::generate();
        $f->g->ledger->post($journal, 'FICTIONAL.FEE.AND.PAYOUT', new \DateTimeImmutable('2026-08-10'), [
            new \Domain\Finance\LedgerLine($f->expense, new \Domain\Finance\ValueObject\Money(345, 'USD')),
            new \Domain\Finance\LedgerLine($f->bank, new \Domain\Finance\ValueObject\Money(12000, 'USD')),
            new \Domain\Finance\LedgerLine($f->g->bank, new \Domain\Finance\ValueObject\Money(-12345, 'USD')),
        ], 'Fictional combined actual fee and bank journal.');
        $f->provider->items[] = array_replace($f->source, [
            'kind' => 'payout', 'transaction_id' => 'txn_payout', 'source_id' => 'po_fictional',
            'gross_minor' => -12000, 'fee_minor' => 0, 'net_minor' => -12000,
            'payment_id' => null, 'intent' => null, 'payout_id' => 'po_fictional', 'payout_minor' => 12000,
        ]);
        $money = $s->sql->rows('sis_journals');
        foreach (['transaction' => 'txn_fictional', 'payout' => 'po_fictional'] as $kind => $reference) {
            $r = $f->service->inspect($f->g->connection, $kind, $reference);
            $r = $f->service->reviewAssociation($r['source_token'], array_replace($f->input(), [
                'unrecorded' => false, 'existing_confirmed' => true, 'allocate' => true,
            ]), 'Fictional reviewed slice of the combined journal.', $journal);
            $saved = $f->service->confirm($r['review_token']);
            if ($kind === 'transaction') {
                $fee = $saved;
                try {
                    $c->save();
                    self::fail('An incomplete shared journal supplied whole-statement certification.');
                } catch (\InvalidArgumentException) {
                    self::assertTrue(true);
                }
            }
        }
        $c->save();
        $record = $c->service->show($c->id);
        self::assertTrue($record['source_current']);
        $r = $f->service->reviewCorrection(
            new EntityId($fee['id']),
            1,
            '2026-08-10',
            'Fictional fee allocation release.',
        );
        $f->service->confirm($r['review_token']);
        self::assertFalse($c->service->show($c->id)['source_current']);
        $c->save('reopen', 1);
        self::assertCount(2, $c->service->show($c->id)['history']);
        self::assertSame($money, $s->sql->rows('sis_journals'));
    }

    public function testIncompleteReplayCannotSupplyAvailableCapacity(): void
    {
        $f = new JournalAllocationFixture();
        $f->save();
        $s = $f->f->g->sis;
        $ledger = new SettlementLedger(
            new SqlSettlementRepository($s->sql),
            \EventStoreFixture::history($s->connection->queryBuilder())
        );
        $this->expectException(\Domain\Shared\EventSourcing\HistoryReadLimitException::class);
        $ledger->links()->summary($f->journal, new \Domain\Shared\EventSourcing\HistoryReadBudget(maximumEvents: 1));
    }

    public function testGroupedProviderCreditsUseTheirActualNegativeExpenseAmounts(): void
    {
        $f = new JournalAllocationFixture(-500);
        foreach ($f->f->provider->items as &$source) {
            if (str_starts_with($source['transaction_id'], 'txn_allocation_')) {
                $source['gross_minor'] *= -1;
                $source['net_minor'] *= -1;
            }
        }
        unset($source);
        $money = $f->money();
        $a = $f->save();
        $f->save('b');
        $record = $f->f->service->show(new EntityId($a['id']));
        $lines = array_column($record['definition']['existing_journal']['allocation'], 'minor', 'account_id');
        self::assertSame(-200, $lines[$f->f->expense->value]);
        self::assertSame(200, $lines[$f->f->g->bank->value]);
        self::assertTrue($record['journal_allocations']['complete']);
        self::assertSame($money, $f->money());
    }
}
