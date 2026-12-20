<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Lms\Service\MoodleBindingService;

final readonly class MoodleInstallationReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private MoodleBindingService $bindings,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(MoodleInstallationReviewQuery|Query $query): array
    {
        /** @var MoodleInstallationReviewQuery $query */
        return $this->bindings->review($query->reason);
    }
}
