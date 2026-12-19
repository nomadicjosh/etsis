<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Person\Service\PersonSsnService;

final readonly class PersonSsnQueryHandler implements QueryHandler
{
    public function __construct(
        private PersonSsnService $ssn,
    ) {
    }

    public function handle(PersonSsnQuery|Query $query): array
    {
        /** @var PersonSsnQuery $query */
        return $this->ssn->view($query->person);
    }
}
