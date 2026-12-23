<?php

declare(strict_types=1);

namespace Domain\Office\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Office\Service\OfficeService;

final readonly class OfficeDelegatesQueryHandler implements QueryHandler
{
    public function __construct(private OfficeService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(OfficeDelegatesQuery|Query $query): array
    {
        /** @var OfficeDelegatesQuery $query */
        $m = $query;
        return $this->service->delegates($m->office, $m->after);
    }
}
