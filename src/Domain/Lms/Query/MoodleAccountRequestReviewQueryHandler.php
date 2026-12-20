<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Lms\Service\MoodleAccountRequestService;

final readonly class MoodleAccountRequestReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private MoodleAccountRequestService $requests,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(MoodleAccountRequestReviewQuery|Query $query): array
    {
        /** @var MoodleAccountRequestReviewQuery $query */
        return $this->requests->review($query->person, $query->draft, $query->reason);
    }
}
