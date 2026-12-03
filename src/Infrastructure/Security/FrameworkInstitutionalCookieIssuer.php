<?php

declare(strict_types=1);

namespace Infrastructure\Security;

use Defuse\Crypto\{Crypto, Key};
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Service\{InstitutionalCookieIssuer, InstitutionalSignInException};
use Domain\User\ValueObject\{InstitutionalBoundAccount, InstitutionalLoginCookie, VerifiedLoginCookie};
use Infrastructure\Persistence\SqlRecords;
use Qubus\Config\ConfigContainer;

/** Reuses the framework's authenticated envelope with a required protected server-side reference. */
final readonly class FrameworkInstitutionalCookieIssuer implements InstitutionalCookieIssuer
{
    public function __construct(private SqlRecords $sql, private ConfigContainer $config, private Clock $clock)
    {
    }

    public function issue(InstitutionalBoundAccount $bound, EntityId $reference): InstitutionalLoginCookie
    {
        if (!$this->sql->inTransaction()) {
            throw new InstitutionalSignInException();
        }
        $q = $this->sql->quote(...);
        $row = $this->sql->fetch(
            'SELECT ' . $q('token') . ' FROM ' . $q('users')
            . ' WHERE ' . $q('user_id') . ' = ? AND ' . $q('sign_in_enabled') . ' = 1',
            [$bound->account->user->value],
            1
        )[0] ?? null;
        $ttl = $this->config->getConfigKey('cookies.lifetime', 3600);
        if (
            !is_int($ttl) || $ttl < 1 || $ttl > 86400 || $row === null || !is_string($row['token'])
            || $row['token'] === '' || strlen($row['token']) > 2048
        ) {
            throw new InstitutionalSignInException();
        }
        $expires = $this->clock->now()->getTimestamp() + $ttl;
        $value = Crypto::encrypt(json_encode(
            ['version' => 1, 'token' => $row['token'], 'expires' => $expires,
            'institutional_provider' => $bound->provider, 'institutional_session_id' => $reference->value],
            JSON_THROW_ON_ERROR
        ), Key::loadFromAsciiSafeString($this->config->string('app.crypto_key')));
        return new InstitutionalLoginCookie($value, new VerifiedLoginCookie(
            hash('sha256', $value),
            hash('sha256', $row['token']),
            $expires,
            $reference,
            $bound->provider
        ));
    }
}
