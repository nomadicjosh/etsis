<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\RestrictionService;

/** The service authorizes, locks, verifies and audits. */
final readonly class RestrictionQueueQueryHandler implements QueryHandler
{
    public function __construct(private RestrictionService $restrictions)
    {
    }

    public function handle(RestrictionQueueQuery|Query $query): array
    {
        /** @var RestrictionQueueQuery $query */
        return $this->restrictions->queue($query->search, $query->after, $query->assignment, $query->due);
    }
}
