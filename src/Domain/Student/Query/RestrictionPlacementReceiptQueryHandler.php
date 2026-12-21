<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Restriction;
use Domain\Student\Service\RestrictionService;

/** The service authorizes, locks, verifies and audits. */
final readonly class RestrictionPlacementReceiptQueryHandler implements QueryHandler
{
    public function __construct(private RestrictionService $restrictions)
    {
    }

    public function handle(RestrictionPlacementReceiptQuery|Query $query): bool
    {
        /** @var RestrictionPlacementReceiptQuery $query */
        $this->restrictions->placementReceipt(
            new Restriction(
                $query->id,
                $query->person,
                $query->code,
                $query->severity,
                $query->dates,
                $query->blocksStaff,
            ),
            $query->note,
            $query->office,
        );
        return true;
    }
}
