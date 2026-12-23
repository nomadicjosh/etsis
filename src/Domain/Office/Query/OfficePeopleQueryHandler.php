<?php

declare(strict_types=1);

namespace Domain\Office\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Office\Service\OfficeService;

final readonly class OfficePeopleQueryHandler implements QueryHandler
{
    public function __construct(private OfficeService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(OfficePeopleQuery|Query $query): array
    {
        /** @var OfficePeopleQuery $query */
        $m = $query;
        return $this->service->people($m->search, $m->accountsOnly);
    }
}
