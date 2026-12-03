<?php

declare(strict_types=1);

namespace Domain\User\ValueObject;

/** Verified provider identity, not a SIS account, permission grant or sign-in session. */
final readonly class InstitutionalIdentity implements \JsonSerializable
{
    /** Microsoft email is a consistency/display value; it cannot establish an account link. */
    public bool $emailAuthoritative;

    public function __construct(
        public string $provider,
        public string $issuer,
        #[\SensitiveParameter] public string $subject,
        #[\SensitiveParameter] public string $email,
    ) {
        new InstitutionalSubject($provider, $issuer, $subject);
        if (
            $email !== strtolower($email) || strlen($email) > 191
            || filter_var($email, FILTER_VALIDATE_EMAIL) === false
        ) {
            throw new \InvalidArgumentException('A verified institutional identity is required.');
        }
        $this->emailAuthoritative = $provider === 'google';
    }

    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }

    public function __debugInfo(): array
    {
        return ['institutional_identity' => '[protected]'];
    }
}
