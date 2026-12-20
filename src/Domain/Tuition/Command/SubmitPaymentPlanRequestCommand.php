<?php

declare(strict_types=1);

namespace Domain\Tuition\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Record the owner's payment plan request for a bill. */
final readonly class SubmitPaymentPlanRequestCommand implements Command
{
    public function __construct(
        public EntityId $bill,
        public EntityId $operation,
        public int $version,
        public int $installmentCount,
        public string $firstDueOn,
        #[\SensitiveParameter] public string $note,
    ) {
    }
}
