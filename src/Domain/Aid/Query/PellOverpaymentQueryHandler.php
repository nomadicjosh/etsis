<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellOverpaymentService;

final readonly class PellOverpaymentQueryHandler implements QueryHandler
{
    public function __construct(private PellOverpaymentService $service)
    {
    }

    public function handle(PellOverpaymentQuery|Query $query): array
    {
        /** @var PellOverpaymentQuery $q */
        $q = $query;
        return $this->service->show($q->student, $q->year, $q->mode, $q->version);
    }
}
