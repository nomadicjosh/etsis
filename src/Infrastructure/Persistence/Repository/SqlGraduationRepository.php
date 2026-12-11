<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Graduation\GraduationCase;
use Domain\Graduation\Repository\GraduationRepository;
use Domain\Graduation\ValueObject\GraduationSchema;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;
use Infrastructure\Projection\SqlGraduationReportProjection;

final readonly class SqlGraduationRepository implements GraduationRepository
{
    public function __construct(
        private SqlRecords $sql,
        private SqlGraduationReportProjection $reporting,
    ) {
    }

    public function find(EntityId $pursuit): ?array
    {
        return $this->sql->rows(
            "sis_graduation_cases",
            ["id" => $pursuit->value],
            1,
        )[0] ?? null;
    }

    public function save(GraduationCase $root, int $expected): void
    {
        $previous = $this->find(new EntityId((string) $root->aggregateId()));
        $row = self::projection($root);
        if ($expected === 0) {
            $this->sql->insert("sis_graduation_cases", $row);
        } elseif (
            $this->sql->update("sis_graduation_cases", $row, [
                "id" => $row["id"],
                "version" => $expected,
            ]) !== 1
        ) {
            throw new ConcurrentModificationException(
                "The graduation decision changed. Review again.",
            );
        }
        $this->reporting->advance($root, $expected, $previous);
    }

    /** Shared deterministic case row for ordinary writes and explicit recovery. */
    public static function projection(GraduationCase $root): array
    {
        $s = $root->state();
        return [
            "id" => (string) $root->aggregateId(),
            "student_id" => $s["student_id"],
            "version" => $root->playhead(),
            "source_hash" => GraduationSchema::hash($s),
            "eligible" => (int) ($s["eligibility"]["eligible"] ?? false),
        ];
    }

    public function queue(?EntityId $after = null): array
    {
        $q = $this->sql->quote(...);
        return $this->sql->fetch(
            "SELECT * FROM " .
                $q("sis_graduation_cases") .
                " WHERE " .
                $q("eligible") .
                " = ?" .
                ($after === null ? "" : " AND " . $q("id") . " > ?") .
                " ORDER BY " .
                $q("id"),
            [1, ...$after === null ? [] : [$after->value]],
            11,
        );
    }
}
