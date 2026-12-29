<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Catalog\Repository\SectionInstructorRepository;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlSectionInstructorRepository implements SectionInstructorRepository
{
    public function __construct(private SqlRecords $sql)
    {
    }

    public function lock(EntityId $section): void
    {
        $this->sql->lock('sis_sections', $section->value, 'id');
    }

    public function section(EntityId $section): array
    {
        $row = $this->sql->rows('sis_sections', ['id' => $section->value], 1)[0]
        ?? throw new RecordNotFoundException('Section not found.');
        return ['id' => (string) $row['id'], 'code' => (string) $row['code'],
            'faculty_user_id' => $row['faculty_user_id'] === null ? null : (string) $row['faculty_user_id']];
    }

    public function additional(EntityId $section): array
    {
        $q = $this->sql->quote(...);
        $rows = $this->sql->fetch(
            'SELECT i.' . $q('user_id') . ', i.' . $q('person_id') . ', i.' . $q('added_at') . ', p.'
            . $q('given_name') . ', p.' . $q('family_name') . ' FROM ' . $q('sis_section_instructors') . ' i JOIN '
            . $q('sis_persons') . ' p ON p.' . $q('id') . ' = i.' . $q('person_id') . ' WHERE i.'
            . $q('section_id') . ' = ? AND i.' . $q('removed_at') . ' IS NULL ORDER BY i.' . $q('added_at')
            . ', i.' . $q('id'),
            [$section->value],
            21,
        );
        return array_map(static fn(array $r): array => [
            'user_id' => (string) $r['user_id'],
            'person_id' => (string) $r['person_id'],
            'name' => trim($r['given_name'] . ' ' . $r['family_name']),
            'added_at' => (string) $r['added_at'],
        ], $rows);
    }

    public function account(EntityId $user): ?array
    {
        $person = $this->sql->rows('sis_persons', ['owner_user_id' => $user->value], 1)[0] ?? null;
        return $person === null ? null : ['user_id' => $user->value, 'person_id' => (string) $person['id'],
            'name' => trim($person['given_name'] . ' ' . $person['family_name'])];
    }

    public function hasFacultyRole(EntityId $user): bool
    {
        $q = $this->sql->quote(...);
        return $this->sql->fetch(
            'SELECT 1 FROM ' . $q('sis_access_user_roles') . ' ur JOIN ' . $q('sis_access_roles') . ' ar ON ar.'
            . $q('id') . ' = ur.' . $q('role_id') . ' WHERE ur.' . $q('user_id') . ' = ? AND ar.' . $q('name')
            . ' = ?',
            [$user->value, 'faculty'],
            1,
        ) !== [];
    }

    public function add(EntityId $section, EntityId $user, EntityId $person, EntityId $actor, string $at): void
    {
        $this->sql->insert('sis_section_instructors', [
            'id' => EntityId::generate()->value,
            'section_id' => $section->value,
            'user_id' => $user->value,
            'person_id' => $person->value,
            'added_by' => $actor->value,
            'added_at' => $at,
            'removed_by' => null,
            'removed_at' => null,
        ]);
    }

    public function setPrimary(EntityId $section, EntityId $user): void
    {
        $this->sql->update('sis_sections', ['faculty_user_id' => $user->value], ['id' => $section->value]);
    }

    public function end(EntityId $section, EntityId $user, EntityId $actor, string $at): bool
    {
        $q = $this->sql->quote(...);
        return $this->sql->execute(
            'UPDATE ' . $q('sis_section_instructors') . ' SET ' . $q('removed_by') . ' = ?, ' . $q('removed_at')
            . ' = ? WHERE ' . $q('section_id') . ' = ? AND ' . $q('user_id') . ' = ? AND ' . $q('removed_at')
            . ' IS NULL',
            [$actor->value, $at, $section->value, $user->value],
        ) > 0;
    }
}
