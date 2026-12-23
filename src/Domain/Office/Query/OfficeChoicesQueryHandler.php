<?php

declare(strict_types=1);

namespace Domain\Office\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Office\Service\OfficeService;

final readonly class OfficeChoicesQueryHandler implements QueryHandler
{
    public function __construct(private OfficeService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(OfficeChoicesQuery|Query $query): array
    {
        /** @var OfficeChoicesQuery $query */
        $m = $query;
        return $this->service->choices();
    }
}
