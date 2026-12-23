<?php

declare(strict_types=1);

namespace Domain\User\Command;

use Codefy\CommandBus\Command;
use Domain\User\ValueObject\{InstitutionalSignInSecret, VerifiedLoginCookie};

/**
 * Store a new institutional sign-in attempt bound to the controller-generated browser secret, after confirming the
 * browser's current sign-in and disposing of its prior attempt. Only the secret's hash is stored.
 */
final readonly class BeginInstitutionalSignInCommand implements Command, \JsonSerializable
{
    public function __construct(
        public string $provider,
        #[\SensitiveParameter] public InstitutionalSignInSecret $browser,
        #[\SensitiveParameter] public ?string $priorBrowser,
        #[\SensitiveParameter] public ?VerifiedLoginCookie $previous,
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
