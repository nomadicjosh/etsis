<?php

declare(strict_types=1);

namespace Domain\WebsiteForms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\WebsiteForms\Service\WebsiteFormSubmissionService;

final readonly class SubmittedWebsiteFormQueryHandler implements QueryHandler
{
    public function __construct(
        private WebsiteFormSubmissionService $submissions,
    ) {
    }

    public function handle(SubmittedWebsiteFormQuery|Query $query): array
    {
        /** @var SubmittedWebsiteFormQuery $query */
        return $this->submissions->submitted(
            $query->page,
            $query->form,
            $query->csrf,
            $query->ticket,
            $query->answers,
            $query->honeypot,
        );
    }
}
