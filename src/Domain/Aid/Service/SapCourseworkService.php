<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\AcademicRecord\Service\WorkPursuitService;
use Domain\Aid\Repository\SapAssessmentRepository;
use Domain\Aid\ValueObject\SapCourseworkRules;
use Domain\DegreeAudit\Service\AcademicInputVerifier;
use Domain\DegreeAudit\ValueObject\AcademicInputStatus;
use Domain\Gradebook\Service\GradingScaleService;
use Domain\Gradebook\Service\RetainedGradingReader;
use Domain\Gradebook\ValueObject\GradingScaleDefinition;
use Domain\Gradebook\ValueObject\PublishedGradeId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Repository\StudentRecordRepository;

use function Codefy\Framework\Helpers\trans;

/** Internal only: callers authorize inside a transaction; source collection holds the shared student lock. */
final readonly class SapCourseworkService
{
    public function __construct(
        private AcademicInputVerifier $inputs,
        private WorkPursuitService $pursuits,
        private SapAssessmentRepository $records,
        private GradingScaleService $scales,
        private RetainedGradingReader $grading,
        private Clock $clock,
        private StudentRecordRepository $students,
    ) {
    }

    public static function budget(): HistoryReadBudget
    {
        return new HistoryReadBudget(
            maximumPages: 900,
            maximumEvents: 6000,
            maximumBytes: 4194304,
            maximumMilliseconds: 3000
        );
    }

    public function publish(EntityId $program, array $settings, HistoryReadBudget $budget): array
    {
        SapCourseworkRules::settings($settings);
        $rules = $settings + ['grading' => $this->scales->resolve($program, $budget)];
        SapCourseworkRules::policy($rules);
        $this->verifyPolicy($rules, $budget);
        return $rules;
    }

    public function verifyPolicy(array $rules, HistoryReadBudget $budget): void
    {
        SapCourseworkRules::policy($rules);
        $scale = $rules['grading'];
        $id = $scale['program_id'] ?? GradingScaleService::GLOBAL_ID;
        $actual = $this->grading->selected(new EntityId($id), [new EntityId($scale['version_id'])], $budget);
        if (!$actual[$scale['version_id']]->samePolicy(new GradingScaleDefinition($scale['definition']))) {
            throw new CorruptHistoryException();
        }
    }

    public function collect(
        EntityId $student,
        EntityId $pursuit,
        array $term,
        array $rules,
        ?HistoryReadBudget $budget = null
    ): array {
        $this->students->lock($student);
        $budget ??= self::budget();
        $inputs = $this->pursuits->forPursuit($this->inputs->verify($student, $budget), $student, $pursuit, $budget);
        if (
            $inputs->status !== AcademicInputStatus::Verified || array_any(
                $inputs->references,
                static fn(array $r): bool => $r['earlier_history_unknown']
            )
        ) {
            throw new \InvalidArgumentException(trans(
                'Qualify the pursuit attribution and earlier academic history before calculating ' .
                'SAP.'
            ));
        }
        if (
            count($inputs->items) > SapCourseworkRules::MAXIMUM_RECORDS ||
            count($inputs->references) > SapCourseworkRules::MAXIMUM_RECORDS
        ) {
            throw new HistoryReadLimitException();
        }
        $periods = [];
        $rows = [];
        foreach ($inputs->items as $work) {
            $period = $periods[$work['term_id']] ??= $this->records->term(new EntityId($work['term_id']));
            $disposition = match (true) {
                ($work['basis'] ?? null) === 'audit' => 'audit',
                ($work['continuing_education_only'] ?? false) => 'ceu',
                $work['status'] === 'V' => 'voided',
                $period['ends_on'] > $term['ends_on'] => 'future_period',
                default => 'included',
            };
            $rows[] = [
                'id' => $work['id'], 'course_id' => $work['course_id'], 'course_code' => $work['course_code'],
                'course_title' => $work['course_title'], 'origin' => $work['credit_type'], 'status' => $work['status'],
                'period' => $period, 'attempted_milli' => $work['attempted_milli'],
                'completed_milli' => $work['completed_milli'], 'quality_points_milli' => $work['quality_points_milli'],
                'grade' => $work['grade'], 'disposition' => $disposition,
            ];
        }
        usort($rows, static fn(array $a, array $b): int => strcmp($a['id'], $b['id']));
        $references = array_map(static fn(array $r): array => array_intersect_key($r, array_flip([
            'credit_id', 'source_id', 'academic_version', 'registration_version', 'pursuit_version', 'removed',
        ])), $inputs->references);
        usort($references, static fn(array $a, array $b): int => strcmp($a['credit_id'], $b['credit_id']));
        $this->verifyGrades($rows, $rules, $budget);
        $result = ['rows' => $rows, 'references' => $references,
            'source_hash' => SapCourseworkRules::sourceHash($rows, $references),
            'totals' => SapCourseworkRules::calculate($rows, $rules), 'qualified' => true,
            'calculated_on' => $this->clock->now()->format('Y-m-d')];
        SapCourseworkRules::validate($result, $rules);
        if (strlen(json_encode($result, JSON_THROW_ON_ERROR)) > 131072) {
            throw new HistoryReadLimitException();
        }
        return $result;
    }

    public function verifyGrades(
        #[\SensitiveParameter] array $rows,
        array $rules,
        HistoryReadBudget $budget
    ): void {
        $this->verifyPolicy($rules, $budget);
        $scale = $rules['grading'];
        $identity = $scale['program_id'] ?? GradingScaleService::GLOBAL_ID;
        $requested = [$scale['version_id'] => new EntityId($scale['version_id'])];
        foreach ($rows as $row) {
            $grade = $row['grade'];
            if ($row['disposition'] !== 'included' || $row['origin'] !== 'institutional' || $grade === null) {
                continue;
            }
            if ($grade['scale_id'] !== $identity || $grade['scale_version_id'] === null) {
                throw new \InvalidArgumentException(trans(
                    'SAP coursework requires the retained institutional grading policy.'
                ));
            }
            $requested[$grade['scale_version_id']] = new EntityId($grade['scale_version_id']);
        }
        $definitions = $this->grading->selected(new EntityId($identity), array_values($requested), $budget);
        $primary = $definitions[$scale['version_id']];
        foreach ($rows as $row) {
            $grade = $row['grade'];
            if ($row['disposition'] !== 'included' || $row['origin'] !== 'institutional' || $grade === null) {
                continue;
            }
            $publication = $definitions[$grade['scale_version_id']];
            $actual = array_column($publication->definition['grades'], null, 'code')[$grade['code']] ?? null;
            if (
                $actual === null || PublishedGradeId::forVersion(
                    new EntityId($grade['scale_version_id']),
                    $grade['code']
                )->value !== $grade['id']
            ) {
                throw new CorruptHistoryException();
            }
            foreach (['points_milli', 'passes', 'counts_gpa'] as $key) {
                if ($actual[$key] !== $grade[$key]) {
                    throw new CorruptHistoryException();
                }
            }
            if (!$primary->samePolicy($publication)) {
                throw new \InvalidArgumentException(trans(
                    'Reconcile differing grading policies before calculating SAP coursework.'
                ));
            }
        }
    }
}
