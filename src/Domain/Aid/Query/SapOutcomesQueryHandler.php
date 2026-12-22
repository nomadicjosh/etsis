<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\SapOutcomeService;

/** The service authorizes, locks, verifies and audits. */
final readonly class SapOutcomesQueryHandler implements QueryHandler
{
    public function __construct(private SapOutcomeService $outcomes)
    {
    }

    /** @return array<string, mixed> */
    public function handle(SapOutcomesQuery|Query $query): array
    {
        /** @var SapOutcomesQuery $query */
        return $this->outcomes->index($query->student, $query->after, $query->mode);
    }
}
