<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Lms\Service\MoodlePersonLinkService;

final readonly class MoodlePersonLinkQueryHandler implements QueryHandler
{
    public function __construct(
        private MoodlePersonLinkService $links,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(MoodlePersonLinkQuery|Query $query): array
    {
        /** @var MoodlePersonLinkQuery $query */
        return $this->links->status($query->person);
    }
}
