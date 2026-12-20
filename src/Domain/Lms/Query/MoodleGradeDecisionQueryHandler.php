<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Lms\Service\MoodleGradeImportService;

final readonly class MoodleGradeDecisionQueryHandler implements QueryHandler
{
    public function __construct(
        private MoodleGradeImportService $grades,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(MoodleGradeDecisionQuery|Query $query): array
    {
        /** @var MoodleGradeDecisionQuery $query */
        return $this->grades->decided($query->section, $query->candidate, $query->token);
    }
}
