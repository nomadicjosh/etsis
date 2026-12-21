<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\RestrictionService;

/** The service authorizes, locks, verifies and audits. */
final readonly class RestrictionFollowUpQueryHandler implements QueryHandler
{
    public function __construct(private RestrictionService $restrictions)
    {
    }

    public function handle(RestrictionFollowUpQuery|Query $query): array
    {
        /** @var RestrictionFollowUpQuery $query */
        return $this->restrictions->followUp($query->id);
    }
}
