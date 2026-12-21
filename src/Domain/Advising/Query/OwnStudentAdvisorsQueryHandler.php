<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Advising\Service\AdvisorService;

final readonly class OwnStudentAdvisorsQueryHandler implements QueryHandler
{
    public function __construct(private AdvisorService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(OwnStudentAdvisorsQuery|Query $query): array
    {
        /** @var OwnStudentAdvisorsQuery $query */
        $q = $query;
        return $this->service->ownerView($q->student, $q->pursuit);
    }
}
