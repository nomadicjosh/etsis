<?php

declare(strict_types=1);

namespace Domain\WebsiteForms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\WebsiteForms\Service\NewsletterService;

final readonly class NewsletterConnectionQueryHandler implements QueryHandler
{
    public function __construct(
        private NewsletterService $service,
    ) {
    }

    public function handle(NewsletterConnectionQuery|Query $query): array
    {
        /** @var NewsletterConnectionQuery $query */
        return $this->service->show($query->id);
    }
}
