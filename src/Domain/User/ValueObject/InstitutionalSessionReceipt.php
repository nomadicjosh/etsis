<?php

declare(strict_types=1);

namespace Domain\User\ValueObject;

use Domain\Shared\ValueObject\EntityId;

/** A completed sign-in read back: the session cookie is sealed under the secret the controller generated. */
final readonly class InstitutionalSessionReceipt implements \JsonSerializable
{
    public function __construct(#[\SensitiveParameter] public string $sealed)
    {
    }

    public static function seal(
        #[\SensitiveParameter] InstitutionalSignInSecret $secret,
        #[\SensitiveParameter] InstitutionalLoginCookie $cookie,
    ): self {
        $proof = $cookie->proof;
        return new self($secret->seal(json_encode([
            'value' => $cookie->value, 'cookie_hash' => $proof->cookieHash, 'token_hash' => $proof->tokenHash,
            'expires_at' => $proof->expiresAt, 'session_id' => $proof->sessionId?->value, 'method' => $proof->method,
        ], JSON_THROW_ON_ERROR)));
    }

    public function open(#[\SensitiveParameter] InstitutionalSignInSecret $secret): InstitutionalLoginCookie
    {
        $data = json_decode($secret->open($this->sealed), true, 3, JSON_THROW_ON_ERROR);
        if (
            !is_array($data) || !is_string($data['value'] ?? null) || !is_string($data['cookie_hash'] ?? null)
            || !is_string($data['token_hash'] ?? null) || !is_int($data['expires_at'] ?? null)
            || !is_string($data['session_id'] ?? null) || !is_string($data['method'] ?? null)
            || !hash_equals($data['cookie_hash'], hash('sha256', $data['value']))
        ) {
            throw new \InvalidArgumentException('Invalid institutional sign-in handoff.');
        }
        return new InstitutionalLoginCookie($data['value'], new VerifiedLoginCookie(
            $data['cookie_hash'],
            $data['token_hash'],
            $data['expires_at'],
            new EntityId($data['session_id']),
            $data['method']
        ));
    }

    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }

    public function __debugInfo(): array
    {
        return ['institutional_session_receipt' => '[protected]'];
    }
}
