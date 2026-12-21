<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Advising\Service\AdvisorService;

final readonly class AdvisedStudentsQueryHandler implements QueryHandler
{
    public function __construct(private AdvisorService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AdvisedStudentsQuery|Query $query): array
    {
        /** @var AdvisedStudentsQuery $query */
        $q = $query;
        return $this->service->mine($q->search, $q->after);
    }
}
