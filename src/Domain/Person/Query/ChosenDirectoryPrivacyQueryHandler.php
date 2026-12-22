<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Person\Service\DirectoryPrivacyService;

final readonly class ChosenDirectoryPrivacyQueryHandler implements QueryHandler
{
    public function __construct(
        private DirectoryPrivacyService $service,
    ) {
    }

    public function handle(ChosenDirectoryPrivacyQuery|Query $query): array
    {
        /** @var ChosenDirectoryPrivacyQuery $query */
        return $this->service->chosen($query->choice);
    }
}
