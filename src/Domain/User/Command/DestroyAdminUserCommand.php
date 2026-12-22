<?php

declare(strict_types=1);

namespace Domain\User\Command;

use Codefy\CommandBus\Command;
use Domain\User\Validator\DestroyUserValidator;

final readonly class DestroyAdminUserCommand implements Command
{
    public function __construct(
        public DestroyUserValidator $data,
    ) {
    }
}
