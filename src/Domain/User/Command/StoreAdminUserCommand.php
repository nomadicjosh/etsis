<?php

declare(strict_types=1);

namespace Domain\User\Command;

use Codefy\CommandBus\Command;
use Domain\User\Validator\StoreUserValidator;

final readonly class StoreAdminUserCommand implements Command
{
    public function __construct(
        public StoreUserValidator $data,
    ) {
    }
}
