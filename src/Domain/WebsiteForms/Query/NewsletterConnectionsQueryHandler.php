<?php

declare(strict_types=1);

namespace Domain\WebsiteForms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\WebsiteForms\Service\NewsletterService;

final readonly class NewsletterConnectionsQueryHandler implements QueryHandler
{
    public function __construct(
        private NewsletterService $service,
    ) {
    }

    public function handle(NewsletterConnectionsQuery|Query $query): array
    {
        /** @var NewsletterConnectionsQuery $query */
        return $this->service->directory($query->after, $query->choices);
    }
}
