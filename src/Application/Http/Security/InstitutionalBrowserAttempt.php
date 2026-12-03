<?php

declare(strict_types=1);

namespace Application\Http\Security;

/** Authenticated temporary HTTP context only; never an identity or an authenticated SIS session. */
final readonly class InstitutionalBrowserAttempt implements \JsonSerializable
{
    public function __construct(
        public string $provider,
        #[\SensitiveParameter] public string $secret,
        public string $stateHash,
        public int $expiresAt,
        public ?string $previousCookieHash,
        public array $continuation,
    ) {
    }

    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }

    public function __debugInfo(): array
    {
        return ['institutional_browser_attempt' => '[protected]'];
    }
}
