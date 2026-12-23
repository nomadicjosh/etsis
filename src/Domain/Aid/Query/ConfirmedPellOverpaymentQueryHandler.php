<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellOverpaymentService;

final readonly class ConfirmedPellOverpaymentQueryHandler implements QueryHandler
{
    public function __construct(private PellOverpaymentService $service)
    {
    }

    public function handle(ConfirmedPellOverpaymentQuery|Query $query): array
    {
        /** @var ConfirmedPellOverpaymentQuery $q */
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
