<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Person\Service\PersonContactService;

final readonly class CurrentContactQueryHandler implements QueryHandler
{
    public function __construct(
        private PersonContactService $contacts,
    ) {
    }

    public function handle(CurrentContactQuery|Query $query): array
    {
        /** @var CurrentContactQuery $query */
        return $this->contacts->view($query->person);
    }
}
