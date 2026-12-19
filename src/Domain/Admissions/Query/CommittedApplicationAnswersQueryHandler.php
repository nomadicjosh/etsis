<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\ApplicationRevisionService;

final readonly class CommittedApplicationAnswersQueryHandler implements QueryHandler
{
    public function __construct(private ApplicationRevisionService $revisions)
    {
    }

    public function handle(CommittedApplicationAnswersQuery|Query $query): array
    {
        /** @var CommittedApplicationAnswersQuery $query */
        return $this->revisions->committed($query->application, $query->token, $query->mine);
    }
}
