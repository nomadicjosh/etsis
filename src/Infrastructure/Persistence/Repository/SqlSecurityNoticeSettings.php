<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Shared\Service\SecurityNoticeSettings;
use Domain\Workspace\Repository\InstitutionProfileRepository;
use Infrastructure\Persistence\SqlRecords;

/** Read fresh on every call from the single institution profile row; a missing row or column keeps notices on. */
final readonly class SqlSecurityNoticeSettings implements SecurityNoticeSettings
{
    public function __construct(private SqlRecords $sql)
    {
    }

    public function newBrowser(): bool
    {
        return $this->enabled('notify_new_browser');
    }

    public function signInAccess(): bool
    {
        return $this->enabled('notify_sign_in_access');
    }

    private function enabled(string $column): bool
    {
        $row = $this->sql->rows('sis_institution_profile', ['id' => InstitutionProfileRepository::ID], 1)[0] ?? null;
        return !is_array($row) || !array_key_exists($column, $row) || (int) $row[$column] !== 0;
    }
}
