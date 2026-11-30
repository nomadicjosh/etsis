<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Communications\Repository\SmsRepository;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlSmsRepository implements SmsRepository
{
    public const string SETTINGS_ID = '00000000000000000000000001';

    public function __construct(private SqlRecords $sql)
    {
    }

    public function settings(bool $lock = false): array
    {
        if ($lock) {
            $this->sql->lock('sis_sms_settings', self::SETTINGS_ID, 'version');
        }
        return $this->sql->one('sis_sms_settings', ['id' => self::SETTINGS_ID]);
    }

    public function saveSettings(array $values, int $version): void
    {
        if ($this->sql->update('sis_sms_settings', $values, ['id' => self::SETTINGS_ID, 'version' => $version]) !== 1) {
            throw new ConcurrentModificationException();
        }
    }

    public function preference(EntityId $person): ?array
    {
        return $this->sql->rows('sis_sms_preferences', ['id' => $person->value], 1)[0] ?? null;
    }

    public function savePreference(array $values, int $version): void
    {
        if ($version === 0) {
            $this->sql->insert('sis_sms_preferences', $values);
        } elseif (
            $this->sql->update('sis_sms_preferences', $values, [
            'id' => $values['id'], 'version' => $version,
            ]) !== 1
        ) {
            throw new ConcurrentModificationException();
        }
    }

    public function personForUser(EntityId $user): EntityId
    {
        $rows = $this->sql->rows('sis_persons', ['owner_user_id' => $user->value], 2);
        if (count($rows) !== 1) {
            throw new AccessDeniedException();
        }
        $id = new EntityId($rows[0]['id']);
        if ($this->owner($id, true)->value !== $user->value) {
            throw new AccessDeniedException();
        }
        return $id;
    }

    public function owner(EntityId $person, bool $enabled = false): EntityId
    {
        $row = $this->sql->one('sis_persons', ['id' => $person->value]);
        if (!is_string($row['owner_user_id'])) {
            throw new AccessDeniedException();
        }
        if ($enabled) {
            $user = $this->sql->one('users', ['user_id' => $row['owner_user_id']]);
            if ((int) $user['sign_in_enabled'] !== 1) {
                throw new AccessDeniedException();
            }
        }
        return new EntityId($row['owner_user_id']);
    }

    public function lockPerson(EntityId $person): void
    {
        $this->sql->lock('sis_persons', $person->value, 'id');
    }

    public function byPhoneKey(string $key): ?array
    {
        return $this->sql->rows('sis_sms_preferences', ['phone_key' => $key], 1)[0] ?? null;
    }

    public function bind(array $row): void
    {
        $this->sql->insert('sis_sms_deliveries', $row);
    }

    public function delivery(EntityId $delivery): ?array
    {
        return $this->sql->rows('sis_sms_deliveries', ['id' => $delivery->value], 1)[0] ?? null;
    }

    public function saveDelivery(array $values, int $version): void
    {
        if (
            $this->sql->update('sis_sms_deliveries', $values, [
            'id' => $values['id'], 'version' => $version,
            ]) !== 1
        ) {
            throw new ConcurrentModificationException();
        }
    }

    public function deliveryStates(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        if (count($ids) > 25) {
            throw new \DomainException('The text delivery inventory exceeds its supported bound.');
        }
        $q = $this->sql->quote(...);
        return $this->sql->fetch('SELECT ' . implode(', ', array_map($q, ['id', 'state', 'protected_data']))
            . ' FROM ' . $q('sis_sms_deliveries') . ' WHERE ' . $q('id') . ' IN ('
            . implode(', ', array_fill(0, count($ids), '?')) . ')', $ids, 26);
    }
}
