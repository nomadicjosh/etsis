<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Catalog\Service\OfferingTemplateService;

final readonly class OfferingTemplatePreparationQueryHandler implements QueryHandler
{
    public function __construct(private OfferingTemplateService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(OfferingTemplatePreparationQuery|Query $query): array
    {
        /** @var OfferingTemplatePreparationQuery $q */
        $q = $query;
        return $this->service->prepare($q->template, $q->version, $q->term);
    }
}
