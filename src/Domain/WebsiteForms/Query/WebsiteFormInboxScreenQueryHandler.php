<?php

declare(strict_types=1);

namespace Domain\WebsiteForms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\WebsiteForms\Service\NewsletterService;
use Domain\WebsiteForms\Service\WebsiteFormInboxService;
use Domain\WebsiteForms\Service\WebsiteFormRoutingService;

final readonly class WebsiteFormInboxScreenQueryHandler implements QueryHandler
{
    public function __construct(
        private WebsiteFormInboxService $inbox,
        private WebsiteFormRoutingService $routing,
        private NewsletterService $newsletters,
    ) {
    }

    public function handle(WebsiteFormInboxScreenQuery|Query $query): array
    {
        /** @var WebsiteFormInboxScreenQuery $query */
        $this->inbox->page();
        return ['can_administer' => $this->routing->canAdminister(),
            'can_manage_newsletters' => $this->newsletters->canManage()];
    }
}
