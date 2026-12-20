<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentDirectoryPrivacy;

final readonly class ApplicationDirectoryPrivacyQueryHandler implements QueryHandler
{
    public function __construct(private StudentDirectoryPrivacy $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(ApplicationDirectoryPrivacyQuery|Query $query): array
    {
        /** @var ApplicationDirectoryPrivacyQuery $m */
        $m = $query;
        return $this->service->application($m->application);
    }
}
