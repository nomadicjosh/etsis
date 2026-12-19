<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Lms\Service\MoodleLaunchService;
use Domain\Lms\ValueObject\MoodleSiteUrl;

final readonly class MoodleLaunchDestinationQueryHandler implements QueryHandler
{
    public function __construct(
        private MoodleLaunchService $launches,
    ) {
    }

    public function handle(MoodleLaunchDestinationQuery|Query $query): MoodleSiteUrl
    {
        /** @var MoodleLaunchDestinationQuery $query */
        return $this->launches->destination();
    }
}
