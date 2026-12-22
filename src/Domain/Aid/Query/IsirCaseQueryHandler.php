<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\IsirCaseService;

/** The service authorizes, locks, verifies and audits. */
final readonly class IsirCaseQueryHandler implements QueryHandler
{
    public function __construct(private IsirCaseService $cases)
    {
    }

    /** @return array<string, mixed> */
    public function handle(IsirCaseQuery|Query $query): array
    {
        /** @var IsirCaseQuery $query */
        return $this->cases->show($query->id);
    }
}
