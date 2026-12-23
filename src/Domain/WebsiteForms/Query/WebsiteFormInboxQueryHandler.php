<?php

declare(strict_types=1);

namespace Domain\WebsiteForms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\WebsiteForms\Service\WebsiteFormInboxService;

final readonly class WebsiteFormInboxQueryHandler implements QueryHandler
{
    public function __construct(
        private WebsiteFormInboxService $inbox,
    ) {
    }

    public function handle(WebsiteFormInboxQuery|Query $query): array
    {
        /** @var WebsiteFormInboxQuery $query */
        return $this->inbox->page(
            $query->after,
            $query->state,
            $query->scope,
        );
    }
}
