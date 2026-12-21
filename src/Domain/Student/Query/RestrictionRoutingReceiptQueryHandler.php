<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\RestrictionService;

/** The service authorizes, locks, verifies and audits. */
final readonly class RestrictionRoutingReceiptQueryHandler implements QueryHandler
{
    public function __construct(private RestrictionService $restrictions)
    {
    }

    public function handle(RestrictionRoutingReceiptQuery|Query $query): bool
    {
        /** @var RestrictionRoutingReceiptQuery $query */
        $this->restrictions->routingReceipt(
            $query->id,
            $query->office,
            $query->operation,
            $query->revision,
            $query->reason,
        );
        return true;
    }
}
