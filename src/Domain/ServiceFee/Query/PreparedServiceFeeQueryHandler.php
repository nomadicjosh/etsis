<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\ServiceFee\Service\ServiceFeeService;

final readonly class PreparedServiceFeeQueryHandler implements QueryHandler
{
    public function __construct(
        private ServiceFeeService $service,
    ) {
    }

    public function handle(PreparedServiceFeeQuery|Query $query): array
    {
        /** @var PreparedServiceFeeQuery $query */
        return $this->service->prepared($query->person, $query->purpose, $query->target, "staff");
    }
}
