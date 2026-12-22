<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Person\Service\PersonProfileEditor;

final readonly class PersonProfileReceiptQueryHandler implements QueryHandler
{
    public function __construct(
        private PersonProfileEditor $people,
    ) {
    }

    public function handle(PersonProfileReceiptQuery|Query $query): ?array
    {
        /** @var PersonProfileReceiptQuery $query */
        return $this->people->receipt($query->id, $query->version, $query->submission);
    }
}
