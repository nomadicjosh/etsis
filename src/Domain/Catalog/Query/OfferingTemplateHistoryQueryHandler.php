<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Catalog\Service\OfferingTemplateService;

final readonly class OfferingTemplateHistoryQueryHandler implements QueryHandler
{
    public function __construct(private OfferingTemplateService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(OfferingTemplateHistoryQuery|Query $query): array
    {
        /** @var OfferingTemplateHistoryQuery $q */
        $q = $query;
        return $this->service->history($q->template, $q->afterVersion);
    }
}
