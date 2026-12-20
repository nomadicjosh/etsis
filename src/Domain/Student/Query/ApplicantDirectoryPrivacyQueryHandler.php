<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentDirectoryPrivacy;

final readonly class ApplicantDirectoryPrivacyQueryHandler implements QueryHandler
{
    public function __construct(private StudentDirectoryPrivacy $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(ApplicantDirectoryPrivacyQuery|Query $query): array
    {
        /** @var ApplicantDirectoryPrivacyQuery $m */
        $m = $query;
        return $this->service->applicant($m->person);
    }
}
