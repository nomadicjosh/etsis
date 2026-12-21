<?php

declare(strict_types=1);

namespace Domain\User\Command;

use Codefy\CommandBus\Command;
use Domain\User\Validator\RegisterUserValidator;

/** Create a public applicant account. Fails with AccountCreationUnavailableException when storage is unavailable. */
final readonly class RegisterPublicAccountCommand implements Command
{
    public function __construct(
        #[\SensitiveParameter] public RegisterUserValidator $account,
    ) {
    }
}
