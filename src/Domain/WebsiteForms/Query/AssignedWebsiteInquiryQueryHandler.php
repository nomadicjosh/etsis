<?php

declare(strict_types=1);

namespace Domain\WebsiteForms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\WebsiteForms\Service\WebsiteFormInboxService;

final readonly class AssignedWebsiteInquiryQueryHandler implements QueryHandler
{
    public function __construct(
        private WebsiteFormInboxService $inbox,
    ) {
    }

    public function handle(AssignedWebsiteInquiryQuery|Query $query): array
    {
        /** @var AssignedWebsiteInquiryQuery $query */
        return $this->inbox->assigned(
            $query->id,
            $query->version,
            $query->inquiryVersion,
            $query->user,
            $query->person,
        );
    }
}
