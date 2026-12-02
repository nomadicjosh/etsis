<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Aid\ValueObject\PellFederalRetryRules;
use Domain\Shared\ValueObject\EntityId;

final class PellFederalRetryFixture
{
    public PellDisbursementReportFixture $f;
    public EntityId $rejected;
    public EntityId $accepted;

    public function __construct()
    {
        require_once __DIR__ . '/PellDisbursementReportFixture.php';
        $this->f = new PellDisbursementReportFixture();
        $facts = $this->f->facts();
        $version = $this->f->posting->p->ledger->load($this->f->posting->award)['version'];
        $first = $this->f->confirm($this->f->review($facts), $facts, $version);
        $this->rejected = new EntityId($first['id']);
        $this->f->respond($this->rejected, 'R');
        $s = $this->f->exchange->f->sis;
        $s->clock->time = $s->clock->time->modify('+1 second');
        $facts = $this->f->facts($this->rejected->value);
        $version = $this->f->posting->p->ledger->load($this->f->posting->award)['version'];
        $retry = $this->f->confirm($this->f->review($facts), $facts, $version);
        $this->accepted = new EntityId($retry['id']);
        $this->f->respond($this->accepted);
    }

    public function input(): array
    {
        return ['kind' => 'resolve_retry', 'accepted_id' => $this->accepted->value,
            'reference' => 'FICTIONAL.CURRENT.COMPLETE.RETRY.RECONCILIATION',
            ...array_fill_keys(PellFederalRetryRules::FLAGS, true)];
    }

    public function review(#[\SensitiveParameter] ?array $input = null): array
    {
        $e = $this->f->exchange;
        return $e->service->review(
            $this->rejected,
            $e->f->ledger->load($this->rejected)['version'],
            $input ?? $this->input(),
            'Fictional original rejection reconciled with actual accepted retry.'
        );
    }

    public function confirm(
        #[\SensitiveParameter] array $review,
        #[\SensitiveParameter] ?array $input = null,
        int $version = 3
    ): array {
        return $this->f->exchange->service->confirm(
            $this->rejected,
            $version,
            $input ?? $this->input(),
            'Fictional original rejection reconciled with actual accepted retry.',
            new EntityId($review['operation_id']),
            $review['review_token']
        );
    }
}
