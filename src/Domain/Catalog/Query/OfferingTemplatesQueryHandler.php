<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Catalog\Service\OfferingTemplateService;

final readonly class OfferingTemplatesQueryHandler implements QueryHandler
{
    public function __construct(private OfferingTemplateService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(OfferingTemplatesQuery|Query $query): array
    {
        /** @var OfferingTemplatesQuery $q */
        $q = $query;
        return $this->service->page($q->active, $q->search, $q->after);
    }
}
