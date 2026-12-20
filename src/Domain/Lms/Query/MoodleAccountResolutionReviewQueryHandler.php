<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Lms\Service\MoodleAccountResolutionService;

final readonly class MoodleAccountResolutionReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private MoodleAccountResolutionService $resolutions,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(MoodleAccountResolutionReviewQuery|Query $query): array
    {
        /** @var MoodleAccountResolutionReviewQuery $query */
        return $this->resolutions->review($query->person, $query->reason);
    }
}
