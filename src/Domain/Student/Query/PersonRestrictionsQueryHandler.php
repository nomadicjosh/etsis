<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\RestrictionService;

/** The service authorizes, locks, verifies and audits. */
final readonly class PersonRestrictionsQueryHandler implements QueryHandler
{
    public function __construct(private RestrictionService $restrictions)
    {
    }

    public function handle(PersonRestrictionsQuery|Query $query): array
    {
        /** @var PersonRestrictionsQuery $query */
        return $this->restrictions->page($query->person, $query->after);
    }
}
