<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\RegistrationService;

final readonly class CourseDropReceiptQueryHandler implements QueryHandler
{
    public function __construct(
        private RegistrationService $registration,
    ) {
    }

    public function handle(CourseDropReceiptQuery|Query $query): array
    {
        /** @var CourseDropReceiptQuery $query */
        return $this->registration->dropReceipt($query->operation, $query->staffStudent);
    }
}
