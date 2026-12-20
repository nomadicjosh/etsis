<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Lms\Service\MoodleAccountRequestService;

final readonly class MoodleAccountRequestApprovalQueryHandler implements QueryHandler
{
    public function __construct(
        private MoodleAccountRequestService $requests,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(MoodleAccountRequestApprovalQuery|Query $query): array
    {
        /** @var MoodleAccountRequestApprovalQuery $query */
        return $this->requests->confirmed($query->person, $query->token);
    }
}
