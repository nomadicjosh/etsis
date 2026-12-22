<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\CampusContentService;

final readonly class ReviewCampusContentQueryHandler implements QueryHandler
{
    public function __construct(
        private CampusContentService $content,
    ) {
    }

    public function handle(ReviewCampusContentQuery|Query $query): array
    {
        /** @var ReviewCampusContentQuery $query */
        return $this->content->review($query->id, $query->action, $query->revision, $query->window, $query->note);
    }
}
