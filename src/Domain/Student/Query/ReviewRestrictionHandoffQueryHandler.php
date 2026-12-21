<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\RestrictionService;

/** The service authorizes, locks, verifies and audits. */
final readonly class ReviewRestrictionHandoffQueryHandler implements QueryHandler
{
    public function __construct(private RestrictionService $restrictions)
    {
    }

    public function handle(ReviewRestrictionHandoffQuery|Query $query): array
    {
        /** @var ReviewRestrictionHandoffQuery $query */
        return $this->restrictions->reviewHandoff($query->id, $query->to, $query->reason);
    }
}
