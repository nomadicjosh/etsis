<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The audited receipt of a recorded plan or plan request. */
final readonly class PaymentPlanReceiptQuery implements Query
{
    public function __construct(
        public EntityId $bill,
        public EntityId $operation,
        public string $mode,
        public ?array $expected = null,
    ) {
    }
}
