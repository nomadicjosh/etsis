<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\NextStepsService;

final readonly class NextStepsQueryHandler implements QueryHandler
{
    public function __construct(
        private NextStepsService $nextSteps,
    ) {
    }

    /** @return array<string, mixed> */
    public function handle(NextStepsQuery|Query $query): array
    {
        /** @var NextStepsQuery $query */
        return $this->nextSteps->forOwner($query->expectedPerson);
    }
}
