<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentDirectoryPrivacy;

final readonly class AccountDirectoryPrivacyQueryHandler implements QueryHandler
{
    public function __construct(private StudentDirectoryPrivacy $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(AccountDirectoryPrivacyQuery|Query $query): array
    {
        /** @var AccountDirectoryPrivacyQuery $m */
        $m = $query;
        return $this->service->account($m->account, $m->student);
    }
}
