<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentStandingService;

final readonly class StandingDefinitionQueryHandler implements QueryHandler
{
    public function __construct(private StudentStandingService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(StandingDefinitionQuery|Query $query): array
    {
        /** @var StandingDefinitionQuery $m */
        $m = $query;
        return $this->service->definition($m->definition);
    }
}
