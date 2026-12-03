<?php

declare(strict_types=1);

namespace Domain\User\Service;

use DateTimeImmutable;
use DateTimeZone;
use Domain\Communications\Service\MessageCipher;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\ValueObject\InstitutionalLoginChallenge;

/** Authenticated temporary protocol material, never client secrets, authorization codes or provider responses. */
final readonly class InstitutionalAttemptData
{
    public function __construct(private MessageCipher $cipher)
    {
    }

    public static function time(int $timestamp): string
    {
        return (new DateTimeImmutable('@' . $timestamp))
            ->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }

    public function seal(array $row, ?InstitutionalLoginChallenge $challenge, string $revision): string
    {
        return $this->cipher->seal(json_encode(['header' => $this->header($row), 'data' => [
            'revision' => $revision,
            'challenge' => $challenge === null ? null : [
                'connectionFingerprint' => $challenge->connectionFingerprint, 'redirectUri' => $challenge->redirectUri,
                'state' => $challenge->state, 'nonce' => $challenge->nonce, 'verifier' => $challenge->verifier,
                'issuedAt' => $challenge->issuedAt,
            ],
        ]], JSON_THROW_ON_ERROR));
    }

    public function open(#[\SensitiveParameter] array $row): array
    {
        try {
            new EntityId($row['id']);
            new EntityId($row['settings_id']);
            if (!in_array($row['provider'], ['google', 'microsoft'], true)) {
                throw new \InvalidArgumentException();
            }
            foreach (['state_hash', 'browser_hash'] as $key) {
                if (!self::secret($row[$key])) {
                    throw new \InvalidArgumentException();
                }
            }
            if (!is_string($row['protected_data']) || strlen($row['protected_data']) > 16384) {
                throw new \InvalidArgumentException();
            }
            $value = json_decode($this->cipher->open($row['protected_data']), true, 10, JSON_THROW_ON_ERROR);
            if (
                !is_array($value) || count($value) !== 2 || ($value['header'] ?? null) !== $this->header($row)
                || !is_array($value['data'] ?? null) || array_keys($value['data']) !== ['revision', 'challenge']
                || !self::secret($value['data']['revision'])
                || !is_int($row['consumed']) || !in_array($row['consumed'], [0, 1], true)
            ) {
                throw new \InvalidArgumentException();
            }
            $issued = DateTimeImmutable::createFromFormat(
                '!Y-m-d\TH:i:s\Z',
                $row['issued_at'],
                new DateTimeZone('UTC')
            );
            if (
                $issued === false || $issued->format('Y-m-d\TH:i:s\Z') !== $row['issued_at']
                || $row['expires_at'] !== self::time($issued->getTimestamp() + 600)
            ) {
                throw new \InvalidArgumentException();
            }
            $challenge = null;
            if ($row['consumed'] === 0) {
                if (!is_array($value['data']['challenge'])) {
                    throw new \InvalidArgumentException();
                }
                $challenge = InstitutionalLoginChallenge::restore($value['data']['challenge']);
                if (
                    !hash_equals($row['state_hash'], hash('sha256', $challenge->state))
                    || $issued->getTimestamp() !== $challenge->issuedAt
                ) {
                    throw new \InvalidArgumentException();
                }
            } elseif ($value['data']['challenge'] !== null) {
                throw new \InvalidArgumentException();
            }
            return ['challenge' => $challenge, 'revision' => $value['data']['revision'],
                'issued_at' => $issued->getTimestamp()];
        } catch (\Throwable) {
            throw new InstitutionalSignInException();
        }
    }

    public static function secret(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[a-f0-9]{64}$/D', $value) === 1;
    }

    public function revision(array $row): string
    {
        return hash('sha256', json_encode($this->header($row), JSON_THROW_ON_ERROR) . ':' . $row['protected_data']);
    }

    private function header(array $row): array
    {
        unset($row['protected_data']);
        $keys = array_keys($row);
        sort($keys);
        if (
            $keys !== [
            'browser_hash', 'consumed', 'expires_at', 'id', 'issued_at', 'provider', 'settings_id', 'state_hash',
            ]
        ) {
            throw new InstitutionalSignInException();
        }
        ksort($row);
        return $row;
    }

    public function __debugInfo(): array
    {
        return ['institutional_attempt_data' => '[protected]'];
    }
}
