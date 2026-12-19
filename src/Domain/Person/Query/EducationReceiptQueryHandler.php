<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Person\Service\EducationBackgroundService;

final readonly class EducationReceiptQueryHandler implements QueryHandler
{
    public function __construct(
        private EducationBackgroundService $education,
    ) {
    }

    public function handle(EducationReceiptQuery|Query $query): ?array
    {
        /** @var EducationReceiptQuery $query */
        return $this->education->receipt(
            $query->staffPerson,
            $query->version,
            $query->submission,
            $query->expectedOwner,
        );
    }
}
