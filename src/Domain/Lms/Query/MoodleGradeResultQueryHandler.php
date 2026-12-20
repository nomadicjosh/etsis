<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Lms\Service\MoodleGradeImportService;

final readonly class MoodleGradeResultQueryHandler implements QueryHandler
{
    public function __construct(
        private MoodleGradeImportService $grades,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(MoodleGradeResultQuery|Query $query): array
    {
        /** @var MoodleGradeResultQuery $query */
        return $this->grades->view($query->section, $query->candidate, $query->assignment);
    }
}
