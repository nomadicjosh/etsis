<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Lms\Service\MoodleGradeImportService;

final readonly class MoodleGradeReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private MoodleGradeImportService $grades,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(MoodleGradeReviewQuery|Query $query): array
    {
        /** @var MoodleGradeReviewQuery $query */
        return $this->grades->review(
            $query->section,
            $query->candidate,
            $query->revision,
            $query->action,
            $query->grade,
            $query->reason,
            $query->effective,
            $query->assignment,
        );
    }
}
