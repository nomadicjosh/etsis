<?php

declare(strict_types=1);

namespace Domain\Import\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Import\Service\CourseHistoryImportService;

final readonly class PreviewCourseHistoryImportQueryHandler implements QueryHandler
{
    public function __construct(
        private CourseHistoryImportService $history,
    ) {
    }

    public function handle(PreviewCourseHistoryImportQuery|Query $query): array
    {
        /** @var PreviewCourseHistoryImportQuery $query */
        return $this->history->preview($query->request);
    }
}
