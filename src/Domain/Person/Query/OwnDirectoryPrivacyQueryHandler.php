<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Person\Service\DirectoryPrivacyService;

final readonly class OwnDirectoryPrivacyQueryHandler implements QueryHandler
{
    public function __construct(
        private DirectoryPrivacyService $service,
    ) {
    }

    public function handle(OwnDirectoryPrivacyQuery|Query $query): array
    {
        /** @var OwnDirectoryPrivacyQuery $query */
        return $this->service->view();
    }
}
