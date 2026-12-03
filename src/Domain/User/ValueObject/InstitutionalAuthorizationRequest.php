<?php

declare(strict_types=1);

namespace Domain\User\ValueObject;

/** Internal HTTP handoff only: set a Secure/HttpOnly/host-only cookie, then redirect without logging. */
final readonly class InstitutionalAuthorizationRequest implements \JsonSerializable
{
    public function __construct(
        public string $provider,
        #[\SensitiveParameter] public string $authorizationUrl,
        #[\SensitiveParameter] public string $browserSecret,
        public int $expiresAt,
        public string $stateHash,
    ) {
    }

    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }

    public function __debugInfo(): array
    {
        return ['institutional_authorization_request' => '[protected]'];
    }
}
