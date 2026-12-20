<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentDirectoryPrivacy;

final readonly class StudentDirectoryPrivacyQueryHandler implements QueryHandler
{
    public function __construct(private StudentDirectoryPrivacy $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(StudentDirectoryPrivacyQuery|Query $query): array
    {
        /** @var StudentDirectoryPrivacyQuery $m */
        $m = $query;
        return $this->service->read($m->student, $m->person);
    }
}
