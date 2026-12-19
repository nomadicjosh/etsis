<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Catalog\Service\OfferingTemplateService;

final readonly class OfferingTemplateReceiptQueryHandler implements QueryHandler
{
    public function __construct(private OfferingTemplateService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(OfferingTemplateReceiptQuery|Query $query): array
    {
        /** @var OfferingTemplateReceiptQuery $q */
        $q = $query;
        return $this->service->receipt($q->template, $q->operation);
    }
}
