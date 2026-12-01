<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Aid\Repository\EligibilityRepository;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlEligibilityRepository implements EligibilityRepository
{
    public function __construct(private SqlRecords $sql)
    {
    }

    public function find(EntityId $id): ?array
    {
        return $this->sql->rows('sis_aid_eligibility', ['id' => $id->value], 1)[0] ?? null;
    }

    public function page(EntityId $student, ?EntityId $after = null): array
    {
        $q = $this->sql->quote(...);
        return $this->sql->fetch(
            'SELECT * FROM ' . $q('sis_aid_eligibility') . ' WHERE ' . $q('student_id') . ' = ?' .
            ($after === null ? '' : ' AND ' . $q('id') . ' > ?') . ' ORDER BY ' . $q('id'),
            [$student->value, ...($after === null ? [] : [$after->value])],
            21
        );
    }

    public function save(EntityId $id, array $row, int $expected): void
    {
        if ($expected === 0) {
            $this->sql->insert('sis_aid_eligibility', ['id' => $id->value] + $row);
        } elseif ($this->sql->update('sis_aid_eligibility', $row, ['id' => $id->value, 'version' => $expected]) !== 1) {
            throw new ConcurrentModificationException();
        }
    }

    public function year(EntityId $student, int $year): array
    {
        $q = $this->sql->quote(...);
        return $this->sql->fetch(
            'SELECT * FROM ' . $q('sis_aid_eligibility') . ' WHERE ' . $q('student_id') . ' = ? AND ' .
            $q('year') . ' = ? ORDER BY ' . $q('id'),
            [$student->value, $year],
            21
        );
    }

    public function term(EntityId $id): array
    {
        $row = $this->sql->one('sis_terms', ['id' => $id->value]);
        return array_intersect_key($row, array_flip(['id', 'code', 'starts_on', 'ends_on']));
    }

    public function terms(int $year, ?EntityId $after = null): array
    {
        $q = $this->sql->quote(...);
        return $this->sql->fetch(
            'SELECT ' . implode(', ', array_map($q, ['id', 'code', 'starts_on', 'ends_on'])) .
            ' FROM ' . $q('sis_terms') . ' WHERE ' . $q('starts_on') . ' >= ? AND ' . $q('ends_on') . ' <= ?' .
            ($after === null ? '' : ' AND ' . $q('id') . ' > ?') . ' ORDER BY ' . $q('id'),
            [$year . '-07-01', ($year + 1) . '-06-30', ...($after === null ? [] : [$after->value])],
            21
        );
    }

    public function lockTerm(EntityId $id): void
    {
        $this->sql->lock('sis_terms', $id->value, 'id');
    }
}
