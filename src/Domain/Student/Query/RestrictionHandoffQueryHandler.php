<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\RestrictionService;

/** The service authorizes, locks, verifies and audits. */
final readonly class RestrictionHandoffQueryHandler implements QueryHandler
{
    public function __construct(private RestrictionService $restrictions)
    {
    }

    public function handle(RestrictionHandoffQuery|Query $query): array
    {
        /** @var RestrictionHandoffQuery $query */
        return $this->restrictions->findHandoff($query->id, $query->operation, $query->compare);
    }
}
