<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Person\Service\PersonSsnService;

final readonly class PersonSsnReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private PersonSsnService $ssn,
    ) {
    }

    public function handle(PersonSsnReviewQuery|Query $query): array
    {
        /** @var PersonSsnReviewQuery $query */
        return $this->ssn->review($query->person, $query->version, $query->number, $query->reason);
    }
}
