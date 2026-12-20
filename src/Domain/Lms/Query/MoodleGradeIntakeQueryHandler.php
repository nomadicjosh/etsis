<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Lms\Service\MoodleGradeImportService;

final readonly class MoodleGradeIntakeQueryHandler implements QueryHandler
{
    public function __construct(
        private MoodleGradeImportService $grades,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(MoodleGradeIntakeQuery|Query $query): array
    {
        /** @var MoodleGradeIntakeQuery $query */
        return $this->grades->requested($query->section, $query->request, $query->reason);
    }
}
