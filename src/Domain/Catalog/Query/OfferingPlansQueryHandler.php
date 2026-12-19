<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Catalog\Service\OfferingService;

final readonly class OfferingPlansQueryHandler implements QueryHandler
{
    public function __construct(
        private OfferingService $offerings,
    ) {
    }

    public function handle(OfferingPlansQuery|Query $query): array
    {
        /** @var OfferingPlansQuery $query */
        return $this->offerings->page($query->after);
    }
}
