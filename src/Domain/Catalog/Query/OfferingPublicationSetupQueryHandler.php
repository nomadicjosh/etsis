<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Catalog\Service\OfferingService;

final readonly class OfferingPublicationSetupQueryHandler implements QueryHandler
{
    public function __construct(
        private OfferingService $offerings,
    ) {
    }

    public function handle(OfferingPublicationSetupQuery|Query $query): array
    {
        /** @var OfferingPublicationSetupQuery $query */
        return $this->offerings->preparePublication($query->operation);
    }
}
