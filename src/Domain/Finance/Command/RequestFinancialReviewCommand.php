<?php

declare(strict_types=1);

namespace Domain\Finance\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Hands an academic case to the finance office. */
final readonly class RequestFinancialReviewCommand implements Command
{
    public function __construct(
        public EntityId $student,
        public EntityId $hiatus,
    ) {
    }
}
