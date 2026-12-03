<?php

declare(strict_types=1);

namespace Domain\User\Service;

use Domain\Communications\Service\MessageCipher;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\ValueObject\InstitutionalSsoConnection;
use Throwable;

use function Codefy\Framework\Helpers\trans;

/** Sealed routing identity/version as well as credential payload. Never expose open() to HTTP. */
final readonly class InstitutionalSsoSettingsData
{
    public function __construct(private MessageCipher $cipher)
    {
    }

    private function header(array $row): array
    {
        unset($row['protected_data']);
        if (isset($row['version'])) {
            $row['version'] = (int) $row['version'];
        }
        ksort($row);
        return $row;
    }

    public function seal(array $row, #[\SensitiveParameter] array $data): string
    {
        return $this->cipher->seal(
            json_encode(['header' => $this->header($row), 'data' => $data], JSON_THROW_ON_ERROR)
        );
    }

    public function open(array $row): array
    {
        try {
            if (!is_string($row['protected_data']) || strlen($row['protected_data']) > 32768) {
                throw new \DomainException();
            }
            $value = json_decode($this->cipher->open($row['protected_data']), true, 12, JSON_THROW_ON_ERROR);
            if (
                !is_array($value) || count($value) !== 2 || ($value['header'] ?? null) !== $this->header($row)
                || !is_array($value['data'] ?? null)
            ) {
                throw new \DomainException();
            }
            return $value['data'];
        } catch (Throwable) {
            throw new \DomainException(trans('The protected institutional sign-in settings need review.'));
        }
    }

    public function configuration(array $row): array
    {
        new EntityId($row['id']);
        if (!in_array($row['provider'], ['google', 'microsoft'], true) || (int) $row['version'] < 0) {
            throw new \DomainException(trans('The institutional sign-in configuration is unavailable.'));
        }
        if ($row['protected_data'] === null && (int) $row['version'] === 0) {
            return ['enabled' => false, 'students_enabled' => false, 'connection' => null];
        }
        $d = $this->open($row);
        if (
            array_keys($d) !== ['enabled', 'students_enabled', 'connection', 'actor_id', 'recorded_at', 'reason']
            || !is_bool($d['enabled']) || !is_bool($d['students_enabled']) || (int) $row['version'] < 1
            || ($d['connection'] !== null && (!is_array($d['connection'])
                || array_keys($d['connection']) !== [
                    'client_id', 'client_secret', 'authority', 'email_domains', 'trust_id',
                ]))
        ) {
            throw new \DomainException(trans('The institutional sign-in configuration is unavailable.'));
        }
        new EntityId($d['actor_id']);
        if ($d['connection'] === null) {
            if ($d['enabled'] || $d['students_enabled']) {
                throw new \DomainException(trans('The institutional sign-in configuration is unavailable.'));
            }
        } else {
            new EntityId($d['connection']['trust_id']);
            $this->connection($row['provider'], $d);
        }
        return $d;
    }

    public function connection(string $provider, #[\SensitiveParameter] array $data): InstitutionalSsoConnection
    {
        $c = $data['connection'];
        return new InstitutionalSsoConnection(
            $provider,
            $c['client_id'],
            $c['client_secret'],
            $c['authority'],
            $c['email_domains']
        );
    }

    public function summary(array $row, #[\SensitiveParameter] array $config): array
    {
        return ['id' => $row['id'], 'provider' => $row['provider'], 'version' => (int) $row['version'],
            'enabled' => $config['enabled'], 'students_enabled' => $config['students_enabled'],
            'client_id' => $config['connection']['client_id'] ?? '',
            'authority' => $config['connection']['authority'] ?? '',
            'email_domains' => $config['connection']['email_domains'] ?? [],
            'secret_configured' => $config['connection'] !== null];
    }

    public function revision(array $row): string
    {
        return hash(
            'sha256',
            json_encode($this->header($row), JSON_THROW_ON_ERROR) . ':' . ($row['protected_data'] ?? '')
        );
    }

    public function __debugInfo(): array
    {
        return ['institutional_sign_in_data' => '[protected]'];
    }
}
