<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Domain\Finance\Service\BillingBatchService;
use Domain\Shared\ValueObject\EntityId;

/** Review a term billing batch; it seals a proof and records nothing. */
final readonly class BillingBatchReviewQuery implements Query
{
    public const MAX_STUDENTS = BillingBatchService::MAX_STUDENTS;

    public function __construct(
        public EntityId $term,
        public array $students,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
