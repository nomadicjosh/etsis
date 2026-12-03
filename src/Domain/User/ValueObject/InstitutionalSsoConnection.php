<?php

declare(strict_types=1);

namespace Domain\User\ValueObject;

use Domain\Shared\Exception\ValidationException;

use function Codefy\Framework\Helpers\trans;

/** Validated confidential-client configuration. Never serialize credentials into a response or job. */
final readonly class InstitutionalSsoConnection implements \JsonSerializable
{
    public function __construct(
        public string $provider,
        public string $clientId,
        #[\SensitiveParameter] public string $clientSecret,
        public string $authority,
        /** @var list<string> Exact institution-controlled email domains. */
        public array $emailDomains,
    ) {
        $uuid = '/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D';
        if (
            !in_array($provider, ['google', 'microsoft'], true)
            || !preg_match('/^[\x21-\x7e]{8,512}$/D', $clientSecret)
            || ($provider === 'microsoft'
                ? (!preg_match($uuid, $clientId) || !preg_match($uuid, $authority))
                : (!preg_match('/^[A-Za-z0-9._-]{6,191}$/D', $clientId) || !self::domain($authority)))
            || !array_is_list($emailDomains) || count($emailDomains) < 1 || count($emailDomains) > 20
            || count(array_unique($emailDomains, SORT_REGULAR)) !== count($emailDomains)
        ) {
            throw self::invalid();
        }
        foreach ($emailDomains as $domain) {
            if (!is_string($domain) || !self::domain($domain)) {
                throw self::invalid();
            }
        }
    }

    public static function domain(string $value): bool
    {
        return strlen($value) <= 191 && $value === strtolower($value)
        && preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{1,62}$/D', $value) === 1;
    }

    public function permitsEmail(string $email): bool
    {
        $domain = strrchr($email, '@');
        return $domain !== false && in_array(substr($domain, 1), $this->emailDomains, true);
    }

    /** Internal binding of an authorization attempt to the exact credentials and trust scope. */
    public function fingerprint(): string
    {
        return hash('sha256', json_encode([$this->provider, $this->clientId, $this->clientSecret,
            $this->authority, $this->emailDomains], JSON_THROW_ON_ERROR));
    }

    private static function invalid(): ValidationException
    {
        return new ValidationException([['field' => 'connection', 'message' => trans(
            'Enter a supported institutional provider, client credentials, authority and exact email domains.'
        )]]);
    }

    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }

    public function __debugInfo(): array
    {
        return ['institutional_sso_connection' => '[protected]'];
    }
}
