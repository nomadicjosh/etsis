<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\CampusService;

final readonly class OwnCourseDropReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private CampusService $campus,
    ) {
    }

    public function handle(OwnCourseDropReviewQuery|Query $query): array
    {
        /** @var OwnCourseDropReviewQuery $query */
        return $this->campus->reviewDrop($query->student, $query->section, $query->enrollment);
    }
}
