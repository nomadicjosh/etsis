<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Domain\AcademicRecord\ValueObject\GradeSnapshot;
use Domain\DegreeAudit\Service\AcademicPolicyEvaluator;
use Domain\DegreeAudit\ValueObject\AcademicGpaScope;
use Domain\DegreeAudit\ValueObject\AuditCalculationPolicy;
use Domain\DegreeAudit\ValueObject\PolicyAttempt;
use Domain\DegreeAudit\ValueObject\RepeatAttemptOrder;
use Domain\DegreeAudit\ValueObject\RepeatCreditPolicy;
use Domain\DegreeAudit\ValueObject\RepeatGpaPolicy;
use Domain\DegreeAudit\ValueObject\TransferGpaPolicy;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Gradebook\ValueObject\GradingScaleSnapshot;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** Frozen, reproducible coursework measurements. Remaining program work is a separate reviewed input. */
final class SapCourseworkRules
{
    public const array SETTINGS = ['repeat_completed', 'repeat_gpa', 'withdrawal_gpa'];
    public const int MAXIMUM_RECORDS = 150;

    public static function settings(array $rules): void
    {
        LedgerSchema::keys($rules, self::SETTINGS);
        if (
            !in_array($rules['repeat_completed'], ['all_eligible', 'highest_earned'], true) ||
            !in_array($rules['repeat_gpa'], ['all_eligible', 'highest_grade', 'latest_eligible'], true) ||
            !in_array($rules['withdrawal_gpa'], ['exclude', 'published'], true)
        ) {
            throw new \InvalidArgumentException(trans('Choose the published SAP repeat and withdrawal treatment.'));
        }
    }

    public static function policy(array $rules): void
    {
        LedgerSchema::keys($rules, [...self::SETTINGS, 'grading']);
        self::settings(array_intersect_key($rules, array_flip(self::SETTINGS)));
        $scale = new GradingScaleSnapshot($rules['grading']);
        if ($scale->data['is_default'] || $scale->data['version_id'] === null) {
            throw new \InvalidArgumentException(trans(
                'Publish a grading scale before enabling recorded SAP coursework.'
            ));
        }
    }

    public static function validate(#[\SensitiveParameter] array $evidence, array $policy): void
    {
        LedgerSchema::keys($evidence, ['rows', 'references', 'source_hash', 'totals', 'qualified', 'calculated_on']);
        SapOutcomeRules::date($evidence['calculated_on']);
        if (
            $evidence['qualified'] !== true || !array_is_list($evidence['rows']) ||
            !array_is_list($evidence['references']) || count($evidence['rows']) > self::MAXIMUM_RECORDS ||
            count($evidence['references']) > self::MAXIMUM_RECORDS ||
            !is_string($evidence['source_hash']) || !preg_match('/^[a-f0-9]{64}$/D', $evidence['source_hash'])
        ) {
            throw new \InvalidArgumentException();
        }
        self::policy($policy);
        $seen = [];
        foreach ($evidence['rows'] as $row) {
            self::row($row);
            if (isset($seen[$row['id']])) {
                throw new \InvalidArgumentException();
            }
            $seen[$row['id']] = true;
        }
        $references = [];
        foreach ($evidence['references'] as $r) {
            LedgerSchema::keys($r, ['credit_id', 'source_id', 'academic_version', 'registration_version',
                'pursuit_version', 'removed']);
            foreach (['credit_id', 'source_id'] as $key) {
                new EntityId($r[$key]);
            }
            foreach (['academic_version', 'pursuit_version'] as $key) {
                if (!is_int($r[$key]) || $r[$key] < 1) {
                    throw new \InvalidArgumentException();
                }
            }
            if (
                !is_bool($r['removed']) || isset($references[$r['credit_id']]) ||
                ($r['registration_version'] !== null &&
                    (!is_int($r['registration_version']) || $r['registration_version'] < 1)) ||
                ($r['removed'] === isset($seen[$r['credit_id']]))
            ) {
                throw new \InvalidArgumentException();
            }
            $references[$r['credit_id']] = true;
        }
        if (array_diff_key($seen, $references) !== []) {
            throw new \InvalidArgumentException();
        }
        if (
            self::sourceHash($evidence['rows'], $evidence['references']) !== $evidence['source_hash'] ||
            LedgerSchema::hash(self::calculate($evidence['rows'], $policy)) !== LedgerSchema::hash($evidence['totals'])
        ) {
            throw new \InvalidArgumentException(trans('The retained SAP coursework calculation is inconsistent.'));
        }
    }

    public static function sourceHash(
        #[\SensitiveParameter] array $rows,
        #[\SensitiveParameter] array $references
    ): string {
        $relevant = array_values(array_filter($rows, static fn(array $r): bool =>
            $r['disposition'] !== 'future_period'));
        $ids = array_flip(array_column($relevant, 'id'));
        return LedgerSchema::hash([$relevant, array_values(array_filter(
            $references,
            static fn(array $r): bool => isset($ids[$r['credit_id']])
        ))]);
    }

    private static function row(#[\SensitiveParameter] array $row): void
    {
        LedgerSchema::keys($row, ['id', 'course_id', 'course_code', 'course_title', 'origin', 'status', 'period',
            'attempted_milli', 'completed_milli', 'quality_points_milli', 'grade', 'disposition']);
        foreach (['id', 'course_id'] as $key) {
            new EntityId($row[$key]);
        }
        SapRules::text($row['course_code'], 96);
        SapRules::text($row['course_title'], 191);
        LedgerSchema::keys($row['period'], ['id', 'code', 'starts_on', 'ends_on']);
        new EntityId($row['period']['id']);
        SapRules::text($row['period']['code'], 80);
        SapOutcomeRules::date($row['period']['starts_on']);
        SapOutcomeRules::date($row['period']['ends_on']);
        if (
            $row['period']['starts_on'] > $row['period']['ends_on'] ||
            !in_array($row['disposition'], ['included', 'future_period', 'voided', 'audit', 'ceu'], true) ||
            $row['status'] === 'D' ||
            (($row['status'] === 'V') !== ($row['disposition'] === 'voided')) ||
            (in_array($row['disposition'], ['audit', 'ceu'], true) &&
                ($row['attempted_milli'] !== 0 || $row['completed_milli'] !== 0 || $row['quality_points_milli'] !== 0))
        ) {
            throw new \InvalidArgumentException();
        }
        new PolicyAttempt(
            new EntityId($row['id']),
            new EntityId($row['course_id']),
            $row['origin'],
            $row['status'],
            $row['attempted_milli'],
            $row['completed_milli'],
            $row['quality_points_milli'],
            $row['grade'] !== null,
            $row['grade'] === null ? null : new GradeSnapshot($row['grade']),
            academicOn: $row['period']['starts_on'],
        );
    }

    /** GPA and degree-credit repeat rules are distinct from SAP attempted-hour accumulation. */
    public static function calculate(#[\SensitiveParameter] array $rows, array $policy): array
    {
        self::policy($policy);
        $attempted = $completed = $transfers = 0;
        $earned = $attempts = [];
        $grades = array_column($policy['grading']['definition']['grades'], null, 'code');
        foreach ($rows as $row) {
            self::row($row);
            if ($row['disposition'] !== 'included') {
                continue;
            }
            if ($row['origin'] === 'transfer') {
                if ($row['status'] !== 'A' || $row['completed_milli'] < 1) {
                    throw new \InvalidArgumentException(trans(
                        'Resolve unaccepted transfer work before calculating SAP.'
                    ));
                }
                // Accepted program transfer hours must enter both sides of SAP pace; GPA remains institutional.
                $transfers += $row['completed_milli'];
                $attempted += $row['completed_milli'];
                continue;
            }
            $attempted += $row['attempted_milli'];
            if ($row['grade'] === null && $row['status'] !== 'W') {
                throw new \InvalidArgumentException(trans(
                    'Record a final or explicit incomplete grade for ended coursework before calculating SAP.'
                ));
            }
            if ($row['grade'] !== null) {
                $grade = $row['grade'];
                $defined = $grades[$grade['code']] ?? null;
                if (
                    $defined === null || $grade['scale_version_id'] === null ||
                    $grade['scale_id'] !== ($policy['grading']['program_id'] ??
                        \Domain\Gradebook\Service\GradingScaleService::GLOBAL_ID)
                ) {
                    throw new \InvalidArgumentException();
                }
                foreach (['points_milli', 'passes', 'counts_gpa'] as $key) {
                    if ($grade[$key] !== $defined[$key]) {
                        throw new \InvalidArgumentException();
                    }
                }
            }
            $credit = $row['status'] === 'W' ? 0 : $row['completed_milli'];
            if ($policy['repeat_completed'] === 'highest_earned') {
                $earned[$row['course_id']] = max($earned[$row['course_id']] ?? 0, $credit);
            } else {
                $completed += $credit;
            }
            if ($row['status'] === 'W' && $policy['withdrawal_gpa'] === 'exclude') {
                continue;
            }
            if ($row['status'] === 'W' && $row['grade'] === null) {
                if ($policy['withdrawal_gpa'] === 'published') {
                    throw new \InvalidArgumentException(trans(
                        'Record the published withdrawal grade before calculating SAP.'
                    ));
                }
                continue;
            }
            $attempts[] = new PolicyAttempt(
                new EntityId($row['id']),
                new EntityId($row['course_id']),
                'institutional',
                $row['status'],
                $row['attempted_milli'],
                $row['completed_milli'],
                $row['quality_points_milli'],
                true,
                new GradeSnapshot($row['grade']),
                academicOn: $row['period']['starts_on'],
            );
        }
        $completed += $transfers + array_sum($earned);
        $versions = [];
        foreach ($attempts as $a) {
            if ($a->grade->facts['scale_version_id'] !== $policy['grading']['version_id']) {
                $versions[$a->grade->facts['scale_version_id']] = true;
            }
        }
        $result = new AcademicPolicyEvaluator()->evaluate($attempts, new AuditCalculationPolicy(
            RepeatCreditPolicy::AllEligible,
            RepeatGpaPolicy::from($policy['repeat_gpa']),
            TransferGpaPolicy::Exclude,
            new EntityId($policy['grading']['version_id']),
            RepeatAttemptOrder::AcademicPeriod,
            $versions,
        ), AcademicGpaScope::Institutional);
        if ($result->gpa === null) {
            throw new \InvalidArgumentException(trans(
                'Resolve ambiguous repeat or grading sources before calculating SAP.'
            ));
        }
        if ($attempted > 10000000 || $completed > $attempted) {
            throw new \InvalidArgumentException();
        }
        return ['attempted_milli' => $attempted, 'completed_milli' => $completed,
            'gpa_milli' => $result->gpa->milli(), 'gpa_credits_milli' => $result->gpa->creditsMilli,
            'quality_points_milli' => $result->gpa->qualityMilli, 'transfer_milli' => $transfers,
            'gpa_treatment' => array_column($result->dispositions, 'gpa', 'id')];
    }
}
