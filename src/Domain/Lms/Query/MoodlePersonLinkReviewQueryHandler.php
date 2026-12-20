<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Lms\Service\MoodlePersonLinkService;

final readonly class MoodlePersonLinkReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private MoodlePersonLinkService $links,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(MoodlePersonLinkReviewQuery|Query $query): array
    {
        /** @var MoodlePersonLinkReviewQuery $query */
        return $this->links->review($query->person, $query->external, $query->reason);
    }
}
