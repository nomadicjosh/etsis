<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Lms\Service\MoodleGradeImportService;

final readonly class MoodleGradeNoticesQueryHandler implements QueryHandler
{
    public function __construct(
        private MoodleGradeImportService $grades,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(MoodleGradeNoticesQuery|Query $query): array
    {
        /** @var MoodleGradeNoticesQuery $query */
        return $this->grades->notices($query->unread, $query->after);
    }
}
