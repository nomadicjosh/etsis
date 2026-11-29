<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Finance\LedgerLine;
use Domain\Finance\ValueObject\Money;
use Domain\Shared\ValueObject\EntityId;

final class JournalAllocationFixture
{
    public SettlementFixture $f;
    public EntityId $journal;

    public function __construct(int $total = 500)
    {
        require_once __DIR__ . '/SettlementFixture.php';
        $this->f = $f = new SettlementFixture();
        foreach (['a' => 200, 'b' => 300, 'c' => 100] as $suffix => $minor) {
            $f->provider->items[] = array_replace($f->source, [
                'transaction_id' => 'txn_allocation_' . $suffix, 'source_id' => null, 'kind' => 'provider_fee',
                'gross_minor' => -$minor, 'fee_minor' => 0, 'net_minor' => -$minor,
                'payment_id' => null, 'intent' => null,
            ]);
        }
        $this->journal = EntityId::generate();
        $f->g->ledger->post($this->journal, 'FICTIONAL.COMBINED', new \DateTimeImmutable('2026-08-10'), [
            new LedgerLine($f->expense, new Money($total, 'USD')),
            new LedgerLine($f->g->bank, new Money(-$total, 'USD')),
        ], 'Fictional combined processor costs.');
    }

    public function review(string $suffix = 'a', bool $allocate = true): array
    {
        $f = $this->f;
        $source = $f->service->inspect($f->g->connection, 'transaction', 'txn_allocation_' . $suffix);
        return $f->service->reviewAssociation($source['source_token'], array_replace($f->input(), [
            'unrecorded' => false, 'existing_confirmed' => true, 'allocate' => $allocate,
        ]), 'Fictional exact combined journal allocation.', $this->journal);
    }

    public function save(string $suffix = 'a'): array
    {
        return $this->f->service->confirm($this->review($suffix)['review_token']);
    }

    public function unlink(array $saved): array
    {
        $id = new EntityId($saved['id']);
        $record = $this->f->service->show($id);
        $review = $this->f->service->reviewCorrection(
            $id,
            $record['version'],
            '2026-08-10',
            'Fictional release of this allocation only.'
        );
        return $this->f->service->confirm($review['review_token']);
    }

    public function money(): array
    {
        return array_map($this->f->g->sis->sql->rows(...), [
            'sis_journals', 'sis_student_accounts', 'sis_account_entries', 'sis_account_balances',
        ]);
    }
}
