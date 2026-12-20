<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentDirectoryPrivacy;

final readonly class HoldSubjectDirectoryPrivacyQueryHandler implements QueryHandler
{
    public function __construct(private StudentDirectoryPrivacy $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(HoldSubjectDirectoryPrivacyQuery|Query $query): array
    {
        /** @var HoldSubjectDirectoryPrivacyQuery $m */
        $m = $query;
        return $this->service->holdSubject($m->person);
    }
}
