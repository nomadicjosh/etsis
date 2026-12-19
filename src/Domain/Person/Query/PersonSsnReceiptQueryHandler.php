<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Person\Service\PersonSsnService;

final readonly class PersonSsnReceiptQueryHandler implements QueryHandler
{
    public function __construct(
        private PersonSsnService $ssn,
    ) {
    }

    public function handle(PersonSsnReceiptQuery|Query $query): array
    {
        /** @var PersonSsnReceiptQuery $query */
        return $this->ssn->receipt(
            $query->person,
            $query->operation,
            $query->version,
            $query->number,
            $query->reason,
            $query->reviewToken,
        );
    }
}
