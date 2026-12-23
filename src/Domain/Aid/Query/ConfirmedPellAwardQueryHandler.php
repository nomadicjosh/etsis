<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellAwardService;

final readonly class ConfirmedPellAwardQueryHandler implements QueryHandler
{
    public function __construct(private PellAwardService $service)
    {
    }

    public function handle(ConfirmedPellAwardQuery|Query $query): array
    {
        /** @var ConfirmedPellAwardQuery $q */
        $q = $query;
        return $this->service->confirmed(
            $q->student,
            $q->year,
            $q->version,
            $q->input,
            $q->reason,
            $q->operation,
            $q->token,
        );
    }
}
