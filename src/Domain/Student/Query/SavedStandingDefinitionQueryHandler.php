<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentStandingService;

final readonly class SavedStandingDefinitionQueryHandler implements QueryHandler
{
    public function __construct(private StudentStandingService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(SavedStandingDefinitionQuery|Query $query): array
    {
        /** @var SavedStandingDefinitionQuery $m */
        $m = $query;
        return $this->service->savedDefinition(
            $m->definition,
            $m->code,
            $m->title,
            $m->active,
            $m->version,
            $m->operation,
        );
    }
}
