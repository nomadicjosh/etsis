<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\IsirService;

/** The service authorizes, locks, verifies and audits. */
final readonly class IsirApplicationsQueryHandler implements QueryHandler
{
    public function __construct(private IsirService $isir)
    {
    }

    /** @return array<string, mixed> */
    public function handle(IsirApplicationsQuery|Query $query): array
    {
        /** @var IsirApplicationsQuery $query */
        return $this->isir->page($query->after);
    }
}
