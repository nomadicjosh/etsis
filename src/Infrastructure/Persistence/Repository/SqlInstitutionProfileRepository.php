<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Shared\ValueObject\EntityId;
use Domain\Workspace\Repository\InstitutionProfileRepository;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlInstitutionProfileRepository implements InstitutionProfileRepository
{
    private const string TABLE = 'sis_institution_profile';

    public function __construct(private SqlRecords $sql)
    {
    }

    public function profile(bool $lock = false): array
    {
        if ($lock) {
            $this->sql->lock(self::TABLE, self::ID, 'version');
        }
        $row = $this->sql->one(self::TABLE, ['id' => self::ID]);
        return [
            'name' => is_string($row['name'] ?? null) ? $row['name'] : null,
            'version' => (int) $row['version'],
            'updated_at' => is_string($row['updated_at'] ?? null) ? $row['updated_at'] : null,
            'notify_new_browser' => (int) ($row['notify_new_browser'] ?? 1) !== 0,
            'notify_sign_in_access' => (int) ($row['notify_sign_in_access'] ?? 1) !== 0,
            'moodle_hide_restricted_contact' => (int) ($row['moodle_hide_restricted_contact'] ?? 1) !== 0,
            'enrollment_verification_enabled' => (int) ($row['enrollment_verification_enabled'] ?? 1) !== 0,
            'enrollment_verification_note' => is_string($row['enrollment_verification_note'] ?? null)
                && $row['enrollment_verification_note'] !== '' ? $row['enrollment_verification_note'] : null,
        ];
    }

    public function save(?string $name, int $version, EntityId $actor, string $at): bool
    {
        return $this->sql->update(self::TABLE, [
            'name' => $name,
            'version' => $version + 1,
            'updated_at' => $at,
            'updated_by' => $actor->value,
        ], ['id' => self::ID, 'version' => $version]) === 1;
    }

    public function saveNotices(bool $newBrowser, bool $signInAccess, int $version, EntityId $actor, string $at): bool
    {
        return $this->sql->update(self::TABLE, [
            'notify_new_browser' => $newBrowser ? 1 : 0,
            'notify_sign_in_access' => $signInAccess ? 1 : 0,
            'version' => $version + 1,
            'updated_at' => $at,
            'updated_by' => $actor->value,
        ], ['id' => self::ID, 'version' => $version]) === 1;
    }

    public function saveMoodlePrivacy(bool $hideRestrictedContact, int $version, EntityId $actor, string $at): bool
    {
        return $this->sql->update(self::TABLE, [
            'moodle_hide_restricted_contact' => $hideRestrictedContact ? 1 : 0,
            'version' => $version + 1,
            'updated_at' => $at,
            'updated_by' => $actor->value,
        ], ['id' => self::ID, 'version' => $version]) === 1;
    }

    public function saveEnrollmentVerification(
        bool $enabled,
        ?string $note,
        int $version,
        EntityId $actor,
        string $at,
    ): bool {
        return $this->sql->update(self::TABLE, [
            'enrollment_verification_enabled' => $enabled ? 1 : 0,
            'enrollment_verification_note' => $note,
            'version' => $version + 1,
            'updated_at' => $at,
            'updated_by' => $actor->value,
        ], ['id' => self::ID, 'version' => $version]) === 1;
    }
}
