<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Advising\Service\AdvisorService;

final readonly class AssignedStudentAdvisorsQueryHandler implements QueryHandler
{
    public function __construct(private AdvisorService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AssignedStudentAdvisorsQuery|Query $query): array
    {
        /** @var AssignedStudentAdvisorsQuery $query */
        $q = $query;
        return $this->service->committed(
            $q->student,
            $q->pursuit,
            $q->operation,
            $q->rows,
            $q->revision,
            $q->reason,
            $q->token,
        );
    }
}
