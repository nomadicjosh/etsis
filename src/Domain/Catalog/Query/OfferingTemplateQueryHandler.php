<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Catalog\Service\OfferingTemplateService;

final readonly class OfferingTemplateQueryHandler implements QueryHandler
{
    public function __construct(private OfferingTemplateService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(OfferingTemplateQuery|Query $query): array
    {
        /** @var OfferingTemplateQuery $q */
        $q = $query;
        return $this->service->view($q->template);
    }
}
