<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\AcademicRecord\Repository\ImportedCreditRepository;
use Domain\AcademicRecord\ValueObject\CreditSnapshot;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlImportedCreditRepository implements ImportedCreditRepository
{
    public const string SOURCES = 'sis_imported_course_credits';

    public function __construct(private SqlRecords $sql)
    {
    }

    public function source(EntityId $credit): ?array
    {
        $rows = $this->sql->rows(self::SOURCES, ['credit_id' => $credit->value], 2);
        if (count($rows) > 1) {
            throw new CorruptHistoryException();
        }
        return $rows[0] ?? null;
    }

    public function credit(EntityId $credit): ?array
    {
        $r = $this->sql->rows('sis_academic_credits', ['id' => $credit->value], 1)[0] ?? null;
        if ($r === null) {
            return null;
        }
        if (($r['basis'] ?? 'standard') !== 'standard' || $r['credit_type'] !== 'institutional') {
            throw new CorruptHistoryException();
        }
        foreach (['attempted_milli', 'completed_milli', 'grade_points_milli', 'version'] as $key) {
            $v = $r[$key];
            if (!is_int($v) && (!is_string($v) || preg_match('/^(0|[1-9][0-9]*)$/D', $v) !== 1)) {
                throw new CorruptHistoryException();
            }
            $r[$key] = (int) $v;
        }
        if ($this->sql->rows('sis_credit_course_versions', ['id' => $credit->value], 1) !== []) {
            throw new CorruptHistoryException();
        }
        $facts = [];
        foreach (CreditSnapshot::FIELDS as $field) {
            if ($field !== 'basis') {
                $facts[$field] = $field === 'course_version_id' ? null : $r[$field];
            }
        }
        return new CreditSnapshot($facts)->facts;
    }

    public function create(array $source, array $credit): void
    {
        $row = new CreditSnapshot($credit)->facts;
        unset($row['course_version_id']);
        $this->sql->insert('sis_academic_credits', $row);
        $this->sql->insert(self::SOURCES, [
            'id' => $source['id'],
            'student_id' => $source['student_id'],
            'credit_id' => $source['credit_id'],
            'term_id' => $source['term_id'],
        ]);
    }

    public function project(array $credit, int $expectedVersion): void
    {
        $row = new CreditSnapshot($credit)->facts;
        $id = $row['id'];
        unset($row['id'], $row['course_version_id']);
        if (
            $this->sql->update('sis_academic_credits', $row, [
                'id' => $id,
                'version' => $expectedVersion,
                'credit_type' => 'institutional',
            ]) !== 1
        ) {
            throw new ConcurrentModificationException('The imported coursework changed. Review it again.');
        }
    }

    public function markStandingRecheck(EntityId $student): void
    {
        $this->sql->insert('sis_standing_rechecks', [
            'id' => EntityId::generate()->value,
            'student_id' => $student->value,
            'marked_at' => time(),
        ]);
    }
}
