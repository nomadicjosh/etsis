<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellPostingService;

final readonly class ConfirmedPellPostingQueryHandler implements QueryHandler
{
    public function __construct(private PellPostingService $service)
    {
    }

    public function handle(ConfirmedPellPostingQuery|Query $query): array
    {
        /** @var ConfirmedPellPostingQuery $q */
        $q = $query;
        return $this->service->confirmed(
            $q->student,
            $q->year,
            $q->version,
            $q->accountVersion,
            $q->input,
            $q->reason,
            $q->operation,
            $q->token,
        );
    }
}
