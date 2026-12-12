<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Payments\ValueObject\SettlementSchema;
use Domain\Shared\ValueObject\EntityId;

final class JournalAssociationFixture
{
    public SettlementFixture $f;
    public EntityId $journal;

    public function __construct(string $kind = 'payment_fee', ?\SisFixture $fixture = null)
    {
        require_once __DIR__ . '/SettlementFixture.php';
        $this->f = new SettlementFixture($fixture);
        if ($kind !== 'payment_fee') {
            $this->f->source = array_replace($this->f->source, ['kind' => $kind,
                'gross_minor' => $kind === 'payout' ? -12000 : -345, 'fee_minor' => 0,
                'net_minor' => $kind === 'payout' ? -12000 : -345, 'payment_id' => null, 'intent' => null,
                'payout_id' => $kind === 'payout' ? 'po_fictional' : null,
                'payout_minor' => $kind === 'payout' ? 12000 : 0,
                'source_id' => $kind === 'payout' ? 'po_fictional' : null]);
            $this->f->provider->items[0] = $this->f->source;
        }
        $this->journal = EntityId::generate();
        $d = ['source' => $this->f->source, 'asset' => ['id' => $this->f->g->bank->value],
            'expense' => $kind === 'payout' ? null : ['id' => $this->f->expense->value],
            'bank' => $kind === 'payout' ? ['id' => $this->f->bank->value] : null, 'action' => 'reconcile'];
        $this->f->g->ledger->post(
            $this->journal,
            'FICTIONAL.MANUAL.COST',
            new \DateTimeImmutable('2026-08-10'),
            SettlementSchema::lines($d),
            'Fictional prior manual processing cost.'
        );
    }

    public function review(): array
    {
        $r = $this->f->service->inspect(
            $this->f->g->connection,
            $this->f->source['kind'] === 'payout' ? 'payout' : 'transaction',
            $this->f->source['payout_id'] ?? 'txn_fictional'
        );
        return $this->f->service->reviewAssociation(
            $r['source_token'],
            array_replace($this->f->input(), ['unrecorded' => false, 'existing_confirmed' => true]),
            'Fictional verified earlier journal association.',
            $this->journal
        );
    }

    public function save(): array
    {
        return $this->f->service->confirm($this->review()['review_token']);
    }
}
