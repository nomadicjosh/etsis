<?php

declare(strict_types=1);

namespace Domain\User\ValueObject;

/** A started sign-in read back: the provider address is sealed under the browser secret the controller holds. */
final readonly class InstitutionalAuthorizationReceipt implements \JsonSerializable
{
    public function __construct(
        public string $provider,
        #[\SensitiveParameter] public string $sealedLocation,
        public int $expiresAt,
        public string $stateHash,
    ) {
    }

    public function open(#[\SensitiveParameter] InstitutionalSignInSecret $browser): InstitutionalAuthorizationRequest
    {
        return new InstitutionalAuthorizationRequest(
            $this->provider,
            $browser->open($this->sealedLocation),
            $browser->value,
            $this->expiresAt,
            $this->stateHash
        );
    }

    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }

    public function __debugInfo(): array
    {
        return ['institutional_authorization_receipt' => '[protected]'];
    }
}
