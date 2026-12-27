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
}
