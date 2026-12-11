<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Catalog\Service\PublishedCourseReader;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transfer\TransferCredit;
use Domain\Transfer\ValueObject\InternalTransferSource;
use Infrastructure\Persistence\Repository\SqlCourseVersionProjection;
use Infrastructure\Persistence\SqlRecords;

/** Builds a bounded write plan from replayed facts. The caller owns receipt checks and the student lock. */
final readonly class SqlTransferFactRepair
{
    private SqlProjectionRecoveryEvidence $evidence;

    public function __construct(private SqlRecords $sql, private HistoricalEventStore $history)
    {
        $this->evidence = new SqlProjectionRecoveryEvidence($sql, $history);
    }

    /** @return array<string,array{before:?array,wanted:array}> */
    public function plan(TransferCredit $root, HistoryReadBudget $budget): array
    {
        $credit = $root->credit() ?? throw new CorruptHistoryException();
        $source = $root->source() ?? throw new CorruptHistoryException();
        $id = $source['award_id'];
        $student = $credit['student_id'];
        $creditId = $credit['id'];
        $current = $this->evidence->row('sis_academic_credits', $creditId);
        if (
            $current !== null && (
            $current['student_id'] !== $student || $current['source_id'] !== $id ||
                $current['credit_type'] !== 'transfer'
            )
        ) {
            throw new CorruptHistoryException();
        }
        $this->assertClaim('sis_academic_credits', ['source_id' => $id], $creditId);
        $award = [
            'id' => $id, 'student_id' => $student, 'credit_id' => $creditId,
            'completed_on' => $root->originalCompletedOn(), 'term_id' => $credit['term_id'],
        ];
        $internal = $source['internal'] ?? null;
        $awardTable = $internal === null ? 'sis_transfer_awards' : 'sis_internal_transfer_awards';
        $otherTable = $internal === null ? 'sis_internal_transfer_awards' : 'sis_transfer_awards';
        if (
            $this->evidence->row($otherTable, $id) !== null ||
            $this->sql->rows($otherTable, ['credit_id' => $creditId], 1) !== []
        ) {
            throw new CorruptHistoryException();
        }
        $this->assertClaim($awardTable, ['credit_id' => $creditId], $id);
        $previous = $this->evidence->row($awardTable, $id);
        if ($previous !== null && ($previous['student_id'] !== $student || $previous['credit_id'] !== $creditId)) {
            throw new CorruptHistoryException();
        }
        if ($internal === null) {
            $award['equivalency_id'] = $source['equivalency_id'];
            if ($previous !== null && $previous['equivalency_id'] !== $award['equivalency_id']) {
                throw new CorruptHistoryException();
            }
            $corrected = $source['completed_on'];
            $award['corrected_completed_on'] = $corrected !== $award['completed_on']
            ? $corrected : (($previous['corrected_completed_on'] ?? null) === $corrected ? $corrected : null);
            foreach (array_unique([$award['completed_on'], $corrected]) as $date) {
                $key = ['student_id' => $student, 'equivalency_id' => $award['equivalency_id']];
                $this->assertClaim($awardTable, $key + ['completed_on' => $date], $id);
                $this->assertClaim($awardTable, $key + ['corrected_completed_on' => $date], $id);
            }
        } else {
            $lineage = array_intersect_key($internal, array_flip([
                'source_credit_id', 'source_pursuit_id', 'source_credential_id', 'receiving_assignment_id',
            ]));
            if ($previous !== null && array_diff_assoc($lineage, $previous) !== []) {
                throw new CorruptHistoryException();
            }
            $this->assertInternalBinding($internal, $student, $creditId);
            $this->assertClaim($awardTable, array_intersect_key($lineage, array_flip([
                'receiving_assignment_id', 'source_credit_id',
            ])), $id);
            $award += $lineage + ['lineage_hash' => InternalTransferSource::hash($internal)];
        }
        $plan = [
            'sis_academic_credits' => ['before' => $current, 'wanted' => $credit + ['basis' => 'standard']],
            $awardTable => ['before' => $previous, 'wanted' => $award],
        ];
        $binding = $this->evidence->row('sis_credit_course_versions', $creditId);
        $version = $root->courseVersion();
        if (($binding['course_version_id'] ?? null) !== $version) {
            if ($binding !== null || $current !== null || $version === null) {
                throw new CorruptHistoryException();
            }
            $course = new EntityId($credit['course_id']);
            $publication = new PublishedCourseReader($this->history)->version($course, new EntityId($version), $budget);
            $retained = new SqlCourseVersionProjection($this->sql)->get(new EntityId($version));
            if ($retained->describe() !== $publication->describe()) {
                throw new CorruptHistoryException();
            }
            $plan['sis_credit_course_versions'] = [
                'before' => null, 'wanted' => ['id' => $creditId, 'course_version_id' => $version],
            ];
        }
        return $plan;
    }

    private function assertInternalBinding(array $lineage, string $student, string $receivingCredit): void
    {
        $original = $this->evidence->row('sis_academic_credits', $lineage['source_credit_id']);
        $source = $this->evidence->row('sis_student_programs', $lineage['source_pursuit_id']);
        $target = $this->evidence->row('sis_student_programs', $lineage['receiving_assignment_id']);
        if (
            $lineage['source_credit_id'] === $receivingCredit ||
            ($original['student_id'] ?? null) !== $student ||
            ($source['student_id'] ?? null) !== $student || ($target['student_id'] ?? null) !== $student
        ) {
            throw new CorruptHistoryException();
        }
    }

    private function assertClaim(string $table, array $key, string $id): void
    {
        foreach ($this->sql->rows($table, $key, 2) as $row) {
            if ($row['id'] !== $id) {
                throw new CorruptHistoryException();
            }
        }
    }

    public function changed(array $plan): bool
    {
        foreach ($plan as $item) {
            if (!$this->same($item['before'], $item['wanted'])) {
                return true;
            }
        }
        return false;
    }

    public function apply(array $plan): void
    {
        foreach ($plan as $table => $item) {
            $before = $item['before'];
            $wanted = $item['wanted'];
            $id = $wanted['id'];
            if ($this->evidence->row($table, $id) !== $before) {
                throw new ConcurrentModificationException();
            }
            if ($before === null) {
                $this->sql->insert($table, $wanted);
            } elseif (!$this->same($before, $wanted) && $this->sql->update($table, $wanted, ['id' => $id]) !== 1) {
                throw new ConcurrentModificationException();
            }
            if (!$this->same($this->evidence->row($table, $id), $wanted)) {
                throw new ConcurrentModificationException();
            }
        }
    }

    private function same(?array $actual, array $wanted): bool
    {
        if ($actual === null || count($actual) !== count($wanted)) {
            return false;
        }
        foreach ($wanted as $key => $value) {
            if (is_int($value) ? (string) $value !== (string) $actual[$key] : $value !== $actual[$key]) {
                return false;
            }
        }
        return true;
    }
}
