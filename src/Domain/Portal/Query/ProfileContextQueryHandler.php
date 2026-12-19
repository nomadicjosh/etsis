<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\CampusService;

final readonly class ProfileContextQueryHandler implements QueryHandler
{
    public function __construct(
        private CampusService $campus,
    ) {
    }

    public function handle(ProfileContextQuery|Query $query): array
    {
        /** @var ProfileContextQuery $query */
        return $this->campus->profileContext($query->expectedPerson);
    }
}
