<?php

declare(strict_types=1);

namespace Domain\User\Command;

use Codefy\CommandBus\Command;

/** Dispose of the institutional attempt the browser secret owns; possession authorizes only disposal. */
final readonly class CancelInstitutionalSignInCommand implements Command, \JsonSerializable
{
    public function __construct(
        #[\SensitiveParameter] public ?string $browser,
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
