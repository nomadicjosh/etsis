<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\ApplicationRevisionService;

final readonly class ApplicationAnswersQueryHandler implements QueryHandler
{
    public function __construct(private ApplicationRevisionService $revisions)
    {
    }

    public function handle(ApplicationAnswersQuery|Query $query): array
    {
        /** @var ApplicationAnswersQuery $query */
        return $this->revisions->current(
            $query->application,
            $query->mine,
            $query->revision,
            $query->original,
            $query->expectedOwner,
        );
    }
}
