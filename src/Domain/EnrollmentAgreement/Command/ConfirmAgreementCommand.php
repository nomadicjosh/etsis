<?php

declare(strict_types=1);

namespace Domain\EnrollmentAgreement\Command;

use Codefy\CommandBus\Command;

/** Confirm a reviewed agreement instruction exactly as reviewed. */
final readonly class ConfirmAgreementCommand implements Command
{
    public function __construct(
        #[\SensitiveParameter] public array $instruction,
        public string $mode,
    ) {
    }
}
