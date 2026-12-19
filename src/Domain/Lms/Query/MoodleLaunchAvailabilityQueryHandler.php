<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Lms\Service\MoodleLaunchService;

final readonly class MoodleLaunchAvailabilityQueryHandler implements QueryHandler
{
    public function __construct(
        private MoodleLaunchService $launches,
    ) {
    }

    public function handle(MoodleLaunchAvailabilityQuery|Query $query): bool
    {
        /** @var MoodleLaunchAvailabilityQuery $query */
        return $this->launches->available();
    }
}
