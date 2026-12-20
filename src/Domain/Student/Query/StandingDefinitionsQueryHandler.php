<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentStandingService;

final readonly class StandingDefinitionsQueryHandler implements QueryHandler
{
    public function __construct(private StudentStandingService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(StandingDefinitionsQuery|Query $query): array
    {
        /** @var StandingDefinitionsQuery $m */
        $m = $query;
        return $this->service->definitions($m->search, $m->after, $m->setup);
    }
}
