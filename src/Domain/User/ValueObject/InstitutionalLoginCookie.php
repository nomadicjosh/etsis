<?php

declare(strict_types=1);

namespace Domain\User\ValueObject;

/** Internal post-commit HTTP handoff only. Never serialize the cookie into a body, job or diagnostics. */
final readonly class InstitutionalLoginCookie implements \JsonSerializable
{
    public function __construct(
        #[\SensitiveParameter] public string $value,
        public VerifiedLoginCookie $proof,
    ) {
    }

    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }

    public function __debugInfo(): array
    {
        return ['institutional_login_cookie' => '[protected]'];
    }
}
