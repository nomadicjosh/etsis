<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Catalog\Service\OfferingTemplateService;

final readonly class OfferingTemplateReviewQueryHandler implements QueryHandler
{
    public function __construct(private OfferingTemplateService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(OfferingTemplateReviewQuery|Query $query): array
    {
        /** @var OfferingTemplateReviewQuery $q */
        $q = $query;
        return $this->service->review($q->template, $q->version, $q->name, $q->recipe);
    }
}
