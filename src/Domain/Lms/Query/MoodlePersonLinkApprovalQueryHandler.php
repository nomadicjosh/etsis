<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Lms\Service\MoodlePersonLinkService;

final readonly class MoodlePersonLinkApprovalQueryHandler implements QueryHandler
{
    public function __construct(
        private MoodlePersonLinkService $links,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(MoodlePersonLinkApprovalQuery|Query $query): array
    {
        /** @var MoodlePersonLinkApprovalQuery $query */
        return $this->links->confirmed($query->person, $query->token);
    }
}
