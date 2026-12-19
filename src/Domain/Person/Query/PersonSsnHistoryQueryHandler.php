<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Person\Service\PersonSsnService;

final readonly class PersonSsnHistoryQueryHandler implements QueryHandler
{
    public function __construct(
        private PersonSsnService $ssn,
    ) {
    }

    public function handle(PersonSsnHistoryQuery|Query $query): array
    {
        /** @var PersonSsnHistoryQuery $query */
        return $this->ssn->timeline($query->person, $query->cursor);
    }
}
