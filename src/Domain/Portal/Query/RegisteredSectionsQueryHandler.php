<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\CampusService;

final readonly class RegisteredSectionsQueryHandler implements QueryHandler
{
    public function __construct(
        private CampusService $campus,
    ) {
    }

    public function handle(RegisteredSectionsQuery|Query $query): array
    {
        /** @var RegisteredSectionsQuery $query */
        return $this->campus->registeredSections($query->person, $query->student, $query->after, $query->enrollment);
    }
}
