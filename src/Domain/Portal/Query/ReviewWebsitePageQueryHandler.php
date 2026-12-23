<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\PagePublicationService;

final readonly class ReviewWebsitePageQueryHandler implements QueryHandler
{
    public function __construct(
        private PagePublicationService $pages,
    ) {
    }

    public function handle(ReviewWebsitePageQuery|Query $query): array
    {
        /** @var ReviewWebsitePageQuery $query */
        return $this->pages->review(
            $query->page,
            $query->action,
            $query->revision,
            $query->window,
            $query->note,
        );
    }
}
