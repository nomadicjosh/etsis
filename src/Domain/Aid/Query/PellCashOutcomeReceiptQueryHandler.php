<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellRecipientCashService;

final readonly class PellCashOutcomeReceiptQueryHandler implements QueryHandler
{
    public function __construct(private PellRecipientCashService $service)
    {
    }

    public function handle(PellCashOutcomeReceiptQuery|Query $query): array
    {
        /** @var PellCashOutcomeReceiptQuery $m */
        $m = $query;
        return $this->service->confirmedOutcome(
            $m->student,
            $m->year,
            $m->id,
            $m->version,
            $m->action,
            $m->reason,
            $m->operation,
            $m->token
        );
    }
}
