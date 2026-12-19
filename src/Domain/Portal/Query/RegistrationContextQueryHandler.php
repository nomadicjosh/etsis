<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\CampusService;

final readonly class RegistrationContextQueryHandler implements QueryHandler
{
    public function __construct(
        private CampusService $campus,
    ) {
    }

    public function handle(RegistrationContextQuery|Query $query): array
    {
        /** @var RegistrationContextQuery $query */
        return $this->campus->registrationContext($query->expectedPerson);
    }
}
