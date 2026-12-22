<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Person\Service\PersonContactService;

final readonly class StaffContactQueryHandler implements QueryHandler
{
    public function __construct(
        private PersonContactService $contacts,
    ) {
    }

    public function handle(StaffContactQuery|Query $query): array
    {
        /** @var StaffContactQuery $query */
        return ['person_id' => $query->person->value] + $this->contacts->staffView($query->person);
    }
}
