<?php

declare(strict_types=1);

namespace Domain\WebsiteForms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\WebsiteForms\Service\WebsiteFormRoutingService;

final readonly class WebsiteFormAdministrationQueryHandler implements QueryHandler
{
    public function __construct(
        private WebsiteFormRoutingService $routing,
    ) {
    }

    public function handle(WebsiteFormAdministrationQuery|Query $query): bool
    {
        /** @var WebsiteFormAdministrationQuery $query */
        $this->routing->authorizeAdministration();
        return true;
    }
}
