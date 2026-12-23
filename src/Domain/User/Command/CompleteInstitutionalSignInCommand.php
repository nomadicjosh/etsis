<?php

declare(strict_types=1);

namespace Domain\User\Command;

use Codefy\CommandBus\Command;
use Domain\User\ValueObject\{InstitutionalSignInSecret, VerifiedLoginCookie};

/**
 * Exchange the provider's answer for a new session. The session cookie is stored only as a hash, so the result
 * is handed back sealed under the controller-generated secret and read once by InstitutionalSessionQuery.
 */
final readonly class CompleteInstitutionalSignInCommand implements Command, \JsonSerializable
{
    public function __construct(
        public string $provider,
        #[\SensitiveParameter] public string $state,
        #[\SensitiveParameter] public string $code,
        #[\SensitiveParameter] public string $browser,
        #[\SensitiveParameter] public ?VerifiedLoginCookie $previous,
        #[\SensitiveParameter] public InstitutionalSignInSecret $handoff,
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
