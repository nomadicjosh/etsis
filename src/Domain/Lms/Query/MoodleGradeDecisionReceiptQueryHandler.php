<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Lms\Service\MoodleGradeImportService;

final readonly class MoodleGradeDecisionReceiptQueryHandler implements QueryHandler
{
    public function __construct(
        private MoodleGradeImportService $grades,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(MoodleGradeDecisionReceiptQuery|Query $query): array
    {
        /** @var MoodleGradeDecisionReceiptQuery $query */
        return $this->grades->confirm($query->section, $query->candidate, $query->token, true);
    }
}
