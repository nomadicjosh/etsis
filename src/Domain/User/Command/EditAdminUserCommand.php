<?php

declare(strict_types=1);

namespace Domain\User\Command;

use Codefy\CommandBus\Command;
use Domain\User\Validator\UpdateUserValidator;

final readonly class EditAdminUserCommand implements Command
{
    public function __construct(
        public UpdateUserValidator $data,
    ) {
    }
}
