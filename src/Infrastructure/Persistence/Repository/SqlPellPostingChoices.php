<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Aid\Repository\PellPostingChoices;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlPellPostingChoices implements PellPostingChoices
{
    public function __construct(private SqlRecords $sql)
    {
    }

    public function account(EntityId $student, EntityId $period): ?array
    {
        return $this->sql->rows('sis_student_accounts', [
            'student_id' => $student->value, 'term_id' => $period->value,
        ], 1)[0] ?? null;
    }

    public function counterparts(?EntityId $after = null, string $kind = 'liability'): array
    {
        if (!in_array($kind, ['liability', 'asset'], true)) {
            throw new \InvalidArgumentException();
        }
        $q = $this->sql->quote(...);
        return $this->sql->fetch('SELECT ' . implode(', ', array_map($q, ['id', 'code', 'title'])) .
            ' FROM ' . $q('sis_ledger_accounts') . ' WHERE ' . $q('currency') . ' = ? AND ' .
            $q('kind') . ' = ?' . ($after === null ? '' : ' AND ' . $q('id') . ' > ?') .
            ' ORDER BY ' . $q('id'), $after === null ? ['USD', $kind] : ['USD', $kind, $after->value], 21);
    }
}
