<?php

declare(strict_types=1);

namespace Domain\WebsiteForms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\WebsiteForms\Service\WebsiteFormInboxService;

final readonly class WebsiteInquiryQueryHandler implements QueryHandler
{
    public function __construct(
        private WebsiteFormInboxService $inbox,
    ) {
    }

    public function handle(WebsiteInquiryQuery|Query $query): array
    {
        /** @var WebsiteInquiryQuery $query */
        return $this->inbox->show(
            $query->id
        );
    }
}
