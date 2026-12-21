<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\RestrictionService;

/** The service authorizes, locks, verifies and audits. */
final readonly class ConfirmedRestrictionHandoffQueryHandler implements QueryHandler
{
    public function __construct(private RestrictionService $restrictions)
    {
    }

    public function handle(ConfirmedRestrictionHandoffQuery|Query $query): array
    {
        /** @var ConfirmedRestrictionHandoffQuery $query */
        return $this->restrictions->handedOff($query->id, $query->reviewToken);
    }
}
