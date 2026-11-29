<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Aid\Repository\SapAssessmentRepository;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlSapAssessmentRepository implements SapAssessmentRepository
{
    public function __construct(private SqlRecords $sql)
    {
    }
    public function find(EntityId $id): ?array
    {
        return $this->sql->rows('sis_sap_assessments', ['id' => $id->value], 1)[0] ?? null;
    }
    public function page(?EntityId $student = null, ?EntityId $after = null): array
    {
        $q = $this->sql->quote(...);
        $where = [$q('kind') . ' = ?'];
        $values = [$student === null ? 'policy' : 'student'];
        if ($student !== null) {
            $where[] = $q('student_id') . ' = ?';
            $values[] = $student->value;
        }
        if ($after !== null) {
            $where[] = $q('id') . ' > ?';
            $values[] = $after->value;
        }
        return $this->sql->fetch('SELECT * FROM ' . $q('sis_sap_assessments') . ' WHERE ' .
            implode(' AND ', $where) . ' ORDER BY ' . $q('id'), $values, 21);
    }
    public function save(EntityId $id, array $row, int $expected): void
    {
        if ($expected === 0) {
            $this->sql->insert('sis_sap_assessments', ['id' => $id->value] + $row);
        } elseif ($this->sql->update('sis_sap_assessments', $row, ['id' => $id->value, 'version' => $expected]) !== 1) {
            throw new ConcurrentModificationException();
        }
    }
    public function term(EntityId $id): array
    {
        return array_intersect_key(
            $this->sql->one('sis_terms', ['id' => $id->value]),
            array_flip(['id', 'code', 'starts_on', 'ends_on'])
        );
    }
    public function lockTerm(EntityId $id): void
    {
        $this->sql->lock('sis_terms', $id->value, 'id');
    }
    public function choices(string $kind, ?EntityId $student = null, ?EntityId $after = null): array
    {
        $table = match ($kind) {
            'programs' => 'sis_programs', 'terms' => 'sis_terms', 'pursuits' => 'sis_student_programs',
            'cohorts' => 'sis_academic_years',
            default => throw new \InvalidArgumentException(),
        };
        if (($kind === 'pursuits') !== ($student !== null)) {
            throw new \InvalidArgumentException();
        }
        $q = $this->sql->quote(...);
        $where = [];
        $params = [];
        if ($student !== null) {
            $where[] = $q('student_id') . ' = ?';
            $params[] = $student->value;
        }
        if ($after !== null) {
            $where[] = $q('id') . ' > ?';
            $params[] = $after->value;
        }
        $columns = $kind === 'pursuits' ? ['id', 'program_id', 'entry_term_id', 'status'] : ['id', 'code'];
        return $this->sql->fetch('SELECT ' . implode(', ', array_map($q, $columns)) . ' FROM ' . $q($table) .
            ($where === [] ? '' : ' WHERE ' . implode(' AND ', $where)) . ' ORDER BY ' . $q('id'), $params, 21);
    }
}
