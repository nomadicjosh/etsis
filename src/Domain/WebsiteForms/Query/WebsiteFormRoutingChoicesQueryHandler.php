<?php

declare(strict_types=1);

namespace Domain\WebsiteForms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\WebsiteForms\Service\WebsiteFormRoutingService;

final readonly class WebsiteFormRoutingChoicesQueryHandler implements QueryHandler
{
    public function __construct(
        private WebsiteFormRoutingService $routing,
    ) {
    }

    public function handle(WebsiteFormRoutingChoicesQuery|Query $query): array
    {
        /** @var WebsiteFormRoutingChoicesQuery $query */
        return $this->routing->choices(
            $query->kind,
            $query->search,
            $query->after,
        );
    }
}
