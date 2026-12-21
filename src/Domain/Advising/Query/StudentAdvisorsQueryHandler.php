<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Advising\Service\AdvisorService;

final readonly class StudentAdvisorsQueryHandler implements QueryHandler
{
    public function __construct(private AdvisorService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(StudentAdvisorsQuery|Query $query): array
    {
        /** @var StudentAdvisorsQuery $query */
        $q = $query;
        return $this->service->view($q->student, $q->pursuit);
    }
}
