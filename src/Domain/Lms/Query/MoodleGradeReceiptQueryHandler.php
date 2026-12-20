<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Lms\Service\MoodleGradeImportService;

final readonly class MoodleGradeReceiptQueryHandler implements QueryHandler
{
    public function __construct(
        private MoodleGradeImportService $grades,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(MoodleGradeReceiptQuery|Query $query): array
    {
        /** @var MoodleGradeReceiptQuery $query */
        return $this->grades->findReceipt($query->section, $query->candidate, $query->operation);
    }
}
