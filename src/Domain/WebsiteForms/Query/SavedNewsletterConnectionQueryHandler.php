<?php

declare(strict_types=1);

namespace Domain\WebsiteForms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\WebsiteForms\Service\NewsletterService;

final readonly class SavedNewsletterConnectionQueryHandler implements QueryHandler
{
    public function __construct(
        private NewsletterService $service,
    ) {
    }

    public function handle(SavedNewsletterConnectionQuery|Query $query): array
    {
        /** @var SavedNewsletterConnectionQuery $query */
        return $this->service->saved($query->id, $query->name, $query->enabled, $query->version);
    }
}
