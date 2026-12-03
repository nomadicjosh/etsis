<?php

declare(strict_types=1);

namespace Domain\User\Service;

use Domain\Communications\Service\MessageCipher;
use Domain\User\ValueObject\InstitutionalSessionContext;

/** Authenticate session routing, credential references and the first atomic revocation state. */
final readonly class InstitutionalSessionData
{
    public function __construct(private MessageCipher $cipher)
    {
    }

    public function seal(array $row, ?InstitutionalSessionContext $context): string
    {
        return $this->cipher->seal(json_encode(['header' => $this->header($row),
            'context' => $context?->fields()], JSON_THROW_ON_ERROR));
    }

    public function open(#[\SensitiveParameter] array $row): ?InstitutionalSessionContext
    {
        try {
            if (!is_string($row['protected_auth']) || strlen($row['protected_auth']) > 16384) {
                throw new \InvalidArgumentException();
            }
            $data = json_decode($this->cipher->open($row['protected_auth']), true, 10, JSON_THROW_ON_ERROR);
            if (
                !is_array($data) || count($data) !== 2 || ($data['header'] ?? null) !== $this->header($row)
                || !array_key_exists('context', $data)
            ) {
                throw new \InvalidArgumentException();
            }
            if ($data['context'] === null && $row['auth_method'] === 'password') {
                return null;
            }
            if (!is_array($data['context'])) {
                throw new \InvalidArgumentException();
            }
            $context = InstitutionalSessionContext::restore($data['context']);
            if ($context->provider !== $row['auth_method'] || $context->user->value !== $row['user_id']) {
                throw new \InvalidArgumentException();
            }
            return $context;
        } catch (\Throwable) {
            throw new \RuntimeException('The protected sign-in context could not be verified.');
        }
    }

    private function header(array $row): array
    {
        unset($row['protected_auth']);
        if (!in_array((string) $row['revoked'], ['0', '1'], true)) {
            throw new \InvalidArgumentException('Use a valid sign-in revocation flag.');
        }
        $row['revoked'] = (int) $row['revoked'];
        $keys = array_keys($row);
        sort($keys);
        if (
            $keys !== ['account_revision', 'auth_method', 'cookie_hash', 'expires_at', 'id', 'observed_at',
            'revoked', 'revoked_at', 'user_id']
        ) {
            throw new \InvalidArgumentException('Use a complete sign-in routing header.');
        }
        ksort($row);
        return $row;
    }

    public function __debugInfo(): array
    {
        return ['institutional_session_data' => '[protected]'];
    }
}
