<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Shared\Service\InstitutionIdentity;
use Domain\Workspace\Repository\InstitutionProfileRepository;
use Domain\Workspace\ValueObject\InstitutionName;
use Infrastructure\Persistence\SqlRecords;

/**
 * The saved institution name, read fresh on every call so long-running workers see a change. Until one is saved,
 * an explicitly configured portal name (PORTAL_NAME) stands in; the product default "etsis" is not an institution.
 */
final readonly class SqlInstitutionIdentity implements InstitutionIdentity
{
    private const string TABLE = 'sis_institution_profile';

    public function __construct(private SqlRecords $sql, private mixed $configuredName = null)
    {
    }

    public function name(): ?string
    {
        if ($this->sql->tableExists(self::TABLE)) {
            $row = $this->sql->rows(self::TABLE, ['id' => InstitutionProfileRepository::ID], 1)[0] ?? null;
            $saved = InstitutionName::stored($row['name'] ?? null);
            if ($saved !== null) {
                return $saved;
            }
        }
        $configured = InstitutionName::stored($this->configuredName);
        return $configured === null || strcasecmp($configured, 'etsis') === 0 ? null : $configured;
    }
}
