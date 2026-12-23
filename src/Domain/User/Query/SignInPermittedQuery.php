<?php

declare(strict_types=1);

namespace Domain\User\Query;

use Codefy\QueryBus\Query;
use Domain\User\ValueObject\VerifiedLoginCookie;

/** Whether the verified browser sign-in is still active; records nothing. */
final readonly class SignInPermittedQuery implements Query, \JsonSerializable
{
    public function __construct(
        #[\SensitiveParameter] public VerifiedLoginCookie $cookie,
    ) {
    }

    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }

    public function __debugInfo(): array
    {
        return [static::class => '[protected]'];
    }
}
