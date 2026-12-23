<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\PagePublicationService;

final readonly class WebsitePageQueryHandler implements QueryHandler
{
    public function __construct(
        private PagePublicationService $pages,
    ) {
    }

    public function handle(WebsitePageQuery|Query $query): array
    {
        /** @var WebsitePageQuery $query */
        return $this->pages->get(
            $query->page
        );
    }
}
