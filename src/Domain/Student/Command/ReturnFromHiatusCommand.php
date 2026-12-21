<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\ValueObject\HiatusReturnPlan;

/** Records a reviewed return from hiatus under the plan’s operation id. */
final readonly class ReturnFromHiatusCommand implements Command
{
    public function __construct(
        public EntityId $student,
        public EntityId $hiatus,
        #[\SensitiveParameter] public HiatusReturnPlan $plan,
        #[\SensitiveParameter] public string $note,
    ) {
    }
}
