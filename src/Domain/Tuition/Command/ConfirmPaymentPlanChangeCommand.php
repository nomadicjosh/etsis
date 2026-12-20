<?php

declare(strict_types=1);

namespace Domain\Tuition\Command;

use Codefy\CommandBus\Command;

/** Record a reviewed template, assignment, plan, cancellation or request decline. */
final readonly class ConfirmPaymentPlanChangeCommand implements Command
{
    public function __construct(
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
