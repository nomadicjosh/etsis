<?php

declare(strict_types=1);

namespace Domain\WebsiteForms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\WebsiteForms\Service\WebsiteFormRoutingService;

final readonly class WebsiteFormRoutingMembersQueryHandler implements QueryHandler
{
    public function __construct(
        private WebsiteFormRoutingService $routing,
    ) {
    }

    public function handle(WebsiteFormRoutingMembersQuery|Query $query): array
    {
        /** @var WebsiteFormRoutingMembersQuery $query */
        return $this->routing->members(
            $query->kind,
            $query->scope,
            $query->form,
            $query->after,
        );
    }
}
