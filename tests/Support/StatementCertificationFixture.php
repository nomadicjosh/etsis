<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Payments\Service\StatementAccountingSources;
use Domain\Payments\Service\StatementCertificationLedger;
use Domain\Payments\Service\StatementCertificationService;
use Domain\Payments\Service\SettlementLedger;
use Domain\Payments\ValueObject\StatementCloseRules;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlSettlementRepository;

final class StatementCertificationFixture
{
    public ProcessorStatementFixture $statement;
    public StatementCertificationService $service;
    public EntityId $working;
    public EntityId $id;
    public EntityId $settlement;

    public function __construct(bool $settle = true, bool $zeroFee = false, ?\SisFixture $fixture = null)
    {
        require_once __DIR__ . '/ProcessorStatementFixture.php';
        $f = $this->statement = new ProcessorStatementFixture(fixture: $fixture);
        if ($zeroFee) {
            $f->f->source['fee_minor'] = 0;
            $f->f->source['net_minor'] = 12345;
            $f->f->provider->items[0] = $f->f->source;
            $f->rows[0]['fee_minor'] = 0;
            $f->rows[0]['net_minor'] = 12345;
        }
        $this->working = new EntityId($f->start()['id']);
        $f->complete();
        $p = $f->store->load($this->working, $f->f->g->sis->access->actor);
        $this->id = StatementCloseRules::id($p['payout']);
        if ($settle) {
            $this->settle();
        }
        $this->service = $this->make();
    }

    public function settle(): void
    {
        $f = $this->statement->f;
        $r = $f->review();
        $this->settlement = new EntityId($f->service->confirm($r['review_token'])['id']);
        $amount = $this->statement->store->load($this->working, $f->g->sis->access->actor)['payout']['amount_minor'];
        $source = array_replace($f->source, ['kind' => 'payout', 'transaction_id' => 'txn_payout',
            'source_id' => 'po_fictional', 'gross_minor' => -$amount, 'fee_minor' => 0, 'net_minor' => -$amount,
            'payment_id' => null, 'intent' => null, 'payout_id' => 'po_fictional', 'payout_minor' => $amount]);
        $f->provider->items[] = $source;
        $r = $f->service->inspect($f->g->connection, 'payout', 'po_fictional');
        $r = $f->service->review($r['source_token'], $f->input(), 'Fictional verified bank payout.');
        $f->service->confirm($r['review_token']);
    }

    public function make(?\Domain\Audit\Repository\AuditTrail $audit = null): StatementCertificationService
    {
        $f = $this->statement;
        $s = $f->f->g->sis;
        $history = \EventStoreFixture::history($s->connection->queryBuilder());
        return new StatementCertificationService(
            new StatementCertificationLedger($history),
            $f->store,
            new StatementAccountingSources(
                new SettlementLedger(new SqlSettlementRepository($s->sql), $history),
                $history
            ),
            $s->access,
            $f->f->g->roles,
            $s->transactions,
            $s->ledgerControl(),
            $audit ?? $s->audit,
            $s->clock,
            new ReviewProof($s->dropCipher, $s->clock)
        );
    }

    public function args(string $action = 'certify', int $version = 0): array
    {
        return [$this->id, $version, $action === 'certify' ? $this->working : null,
            $action === 'certify' ? $this->statement->store->load(
                $this->working,
                $this->statement->f->g->sis->access->actor
            )['version'] : null,
            $action, 'Fictional complete statement accounting review.', true];
    }

    public function save(string $action = 'certify', int $version = 0): array
    {
        $args = $this->args($action, $version);
        $r = $this->service->review(...$args);
        return $this->service->confirm(...[...$args, new EntityId($r['operation_id']), $r['review_token']]);
    }
}
