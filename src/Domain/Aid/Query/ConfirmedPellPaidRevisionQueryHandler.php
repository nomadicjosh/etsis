<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellPaidRevisionService;

final readonly class ConfirmedPellPaidRevisionQueryHandler implements QueryHandler
{
    public function __construct(private PellPaidRevisionService $service)
    {
    }

    public function handle(ConfirmedPellPaidRevisionQuery|Query $query): array
    {
        /** @var ConfirmedPellPaidRevisionQuery $q */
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
