<?php

declare(strict_types=1);

namespace Domain\User\ValueObject;

use Domain\Shared\ValueObject\{DerivedIdentity, EntityId};

/** Stable reference only: a directory assertion is not proof that the browser owns this identity. */
final readonly class InstitutionalSubject implements \JsonSerializable
{
    public function __construct(
        public string $provider,
        public string $issuer,
        #[\SensitiveParameter] public string $subject,
    ) {
        if (
            !in_array($provider, ['google', 'microsoft'], true)
            || ($provider === 'google' ? $issuer !== 'https://accounts.google.com'
                : preg_match('~^https://login\.microsoftonline\.com/[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}'
                    . '-[a-f0-9]{4}-[a-f0-9]{12}/v2\.0$~D', $issuer) !== 1)
            || $subject === '' || strlen($subject) > 255 || preg_match('/[^\x21-\x7e]/', $subject)
            || ($provider === 'microsoft' && preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}'
                . '-[a-f0-9]{4}-[a-f0-9]{12}$/D', $subject) !== 1)
        ) {
            throw new \InvalidArgumentException('A canonical institutional subject is required.');
        }
    }

    public function fields(): array
    {
        return ['provider' => $this->provider, 'issuer' => $this->issuer, 'subject' => $this->subject];
    }

    /** Stable private routing identity, independent of a mutable client, email or encryption key. */
    public function claimId(): EntityId
    {
        return DerivedIdentity::from(
            new EntityId('00000000000000000000000000'),
            'institutional-subject:' . json_encode($this->fields(), JSON_THROW_ON_ERROR)
        );
    }

    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }
    public function __debugInfo(): array
    {
        return ['institutional_subject' => '[protected]'];
    }
}
