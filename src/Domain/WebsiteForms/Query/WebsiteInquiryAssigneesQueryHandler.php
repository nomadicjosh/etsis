<?php

declare(strict_types=1);

namespace Domain\WebsiteForms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\WebsiteForms\Service\WebsiteFormInboxService;

final readonly class WebsiteInquiryAssigneesQueryHandler implements QueryHandler
{
    public function __construct(
        private WebsiteFormInboxService $inbox,
    ) {
    }

    public function handle(WebsiteInquiryAssigneesQuery|Query $query): array
    {
        /** @var WebsiteInquiryAssigneesQuery $query */
        return $this->inbox->assignees(
            $query->id,
            $query->search,
            $query->after,
        );
    }
}
