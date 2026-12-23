<?php

declare(strict_types=1);

namespace Domain\WebsiteForms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\WebsiteForms\Service\WebsiteFormSubmissionService;

final readonly class WebsiteFormTicketQueryHandler implements QueryHandler
{
    public function __construct(
        private WebsiteFormSubmissionService $submissions,
    ) {
    }

    public function handle(WebsiteFormTicketQuery|Query $query): array
    {
        /** @var WebsiteFormTicketQuery $query */
        return $this->submissions->prepare(
            $query->page,
            $query->form,
            $query->locale,
            $query->csrf,
        );
    }
}
