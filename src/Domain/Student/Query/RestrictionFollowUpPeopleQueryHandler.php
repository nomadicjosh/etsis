<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\RestrictionService;

/** The service authorizes, locks, verifies and audits. */
final readonly class RestrictionFollowUpPeopleQueryHandler implements QueryHandler
{
    public function __construct(private RestrictionService $restrictions)
    {
    }

    public function handle(RestrictionFollowUpPeopleQuery|Query $query): array
    {
        /** @var RestrictionFollowUpPeopleQuery $query */
        return $this->restrictions->followUpPeople($query->id, $query->search, $query->after);
    }
}
