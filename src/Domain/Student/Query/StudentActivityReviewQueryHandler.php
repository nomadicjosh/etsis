<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentActivityService;

final readonly class StudentActivityReviewQueryHandler implements QueryHandler
{
    public function __construct(private StudentActivityService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(StudentActivityReviewQuery|Query $query): array
    {
        /** @var StudentActivityReviewQuery $m */
        $m = $query;
        return $this->service->review($m->student, $m->active, $m->effectiveOn, $m->reason, $m->revision);
    }
}
