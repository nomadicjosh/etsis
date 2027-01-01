<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Aid\Repository\SapOutcomeRepository;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlSapOutcomeRepository implements SapOutcomeRepository
{
    public function __construct(private SqlRecords $sql)
    {
    }
    public function find(EntityId $id): ?array
    {
        return $this->sql->rows('sis_sap_outcomes', ['id' => $id->value], 1)[0] ?? null;
    }
    public function page(EntityId $student, ?EntityId $after = null): array
    {
        $q = $this->sql->quote(...);
        return $this->sql->fetch(
            'SELECT * FROM ' . $q('sis_sap_outcomes') . ' WHERE ' . $q('student_id') . ' = ?' .
            ($after === null ? '' : ' AND ' . $q('id') . ' > ?') . ' ORDER BY ' . $q('id'),
            [$student->value, ...($after === null ? [] : [$after->value])],
            21
        );
    }
    public function pendingNoticeCount(EntityId $student): int
    {
        $q = $this->sql->quote(...);
        $row = $this->sql->fetch(
            'SELECT COUNT(*) AS ' . $q('pending') . ' FROM ' . $q('sis_sap_outcomes') . ' WHERE '
            . $q('student_id') . ' = ? AND ' . $q('notice_pending') . ' = 1 AND ' . $q('status') . ' <> ?',
            [$student->value, 'voided'],
            1
        )[0] ?? [];
        return (int) ($row['pending'] ?? 0);
    }

    public function save(EntityId $id, array $row, int $expected): void
    {
        if ($expected === 0) {
            $this->sql->insert('sis_sap_outcomes', ['id' => $id->value] + $row);
        } elseif ($this->sql->update('sis_sap_outcomes', $row, ['id' => $id->value, 'version' => $expected]) !== 1) {
            throw new ConcurrentModificationException();
        }
    }
}
