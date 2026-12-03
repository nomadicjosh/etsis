<?php

declare(strict_types=1);

namespace Infrastructure\Security;

use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Repository\InstitutionalSsoSettingsRepository;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlInstitutionalSsoSettingsRepository implements InstitutionalSsoSettingsRepository
{
    public function __construct(private SqlRecords $sql)
    {
    }

    public function settings(string $provider, bool $lock = false): array
    {
        $row = $this->sql->rows('sis_sso_settings', ['provider' => $provider], 1)[0]
        ?? throw new RecordNotFoundException();
        return $lock ? ($this->sql->current('sis_sso_settings', $row['id'])
            ?? throw new RecordNotFoundException()) : $row;
    }

    public function save(array $row, int $expectedVersion): void
    {
        if (
            $this->sql->update('sis_sso_settings', ['version' => $row['version'],
            'protected_data' => $row['protected_data']], ['id' => $row['id'],
            'provider' => $row['provider'], 'version' => $expectedVersion]) !== 1
        ) {
            throw new ConcurrentModificationException();
        }
    }

    public function receipt(EntityId $operation): ?array
    {
        return $this->sql->rows('sis_sso_setting_receipts', ['id' => $operation->value], 1)[0] ?? null;
    }

    public function accept(array $receipt): void
    {
        $this->sql->insert('sis_sso_setting_receipts', $receipt);
    }
}
