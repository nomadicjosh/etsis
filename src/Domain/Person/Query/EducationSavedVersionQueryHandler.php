<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Person\Service\EducationBackgroundService;

final readonly class EducationSavedVersionQueryHandler implements QueryHandler
{
    public function __construct(
        private EducationBackgroundService $education,
    ) {
    }

    public function handle(EducationSavedVersionQuery|Query $query): int
    {
        /** @var EducationSavedVersionQuery $query */
        return $this->education->savedVersion(
            $query->entries,
            $query->version,
            $query->reason,
            $query->staffPerson,
            $query->action,
            $query->entryKey,
            $query->expectedOwner,
        );
    }
}
