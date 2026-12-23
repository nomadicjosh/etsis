<?php

declare(strict_types=1);

namespace Domain\User\Command;

use Codefy\CommandBus\PropertyCommand;
use Domain\User\ValueObject\UserId;
use Qubus\ValueObjects\StringLiteral\StringLiteral;

final class DeleteUserCommand extends PropertyCommand
{
    public UserId $userId;

    /** Protected reason recorded with the deletion event; never logged. */
    public StringLiteral $reason;

    /** @return array<string, string> */
    public function __debugInfo(): array
    {
        return ['command' => self::class];
    }
}
