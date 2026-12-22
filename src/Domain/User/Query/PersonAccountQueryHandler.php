<?php

declare(strict_types=1);

namespace Domain\User\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\User\Service\PersonAccountEditor;

final readonly class PersonAccountQueryHandler implements QueryHandler
{
    public function __construct(
        private PersonAccountEditor $accounts,
    ) {
    }

    public function handle(PersonAccountQuery|Query $query): array
    {
        /** @var PersonAccountQuery $query */
        return $this->accounts->view($query->person);
    }
}
