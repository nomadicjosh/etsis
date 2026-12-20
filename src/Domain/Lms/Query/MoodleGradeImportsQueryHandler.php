<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Lms\Service\MoodleGradeImportService;

final readonly class MoodleGradeImportsQueryHandler implements QueryHandler
{
    public function __construct(
        private MoodleGradeImportService $grades,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(MoodleGradeImportsQuery|Query $query): array
    {
        /** @var MoodleGradeImportsQuery $query */
        return $this->grades->page($query->section, $query->after);
    }
}
