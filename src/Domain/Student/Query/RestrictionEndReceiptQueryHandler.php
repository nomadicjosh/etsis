<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\RestrictionService;

/** The service authorizes, locks, verifies and audits. */
final readonly class RestrictionEndReceiptQueryHandler implements QueryHandler
{
    public function __construct(private RestrictionService $restrictions)
    {
    }

    public function handle(RestrictionEndReceiptQuery|Query $query): bool
    {
        /** @var RestrictionEndReceiptQuery $query */
        $this->restrictions->endReceipt(
            $query->id,
            $query->endsOn,
            $query->revision,
            $query->operation,
            $query->reason,
        );
        return true;
    }
}
