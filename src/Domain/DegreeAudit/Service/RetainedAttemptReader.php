<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Service;

use Domain\DegreeAudit\ValueObject\AcademicInputSet;
use Domain\DegreeAudit\ValueObject\AuditCalculationPolicy;
use Domain\DegreeAudit\ValueObject\PolicyAttempt;
use Domain\DegreeAudit\ValueObject\RepeatAttemptOrder;
use Domain\DegreeAudit\ValueObject\RepeatGpaPolicy;
use Domain\DegreeAudit\ValueObject\TransferGpaPolicy;
use Domain\Registration\Service\RetainedSectionReader;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadBudget;

/** Resolve chronology only for competing GPA attempts that actually require academic-period ordering. */
final readonly class RetainedAttemptReader
{
    public function __construct(private RetainedSectionReader $sections)
    {
    }

    /** Internal inputs already authorized/verified under the caller's student lock.
     * @return list<PolicyAttempt>
     */
    public function forPolicy(
        AcademicInputSet $inputs,
        AuditCalculationPolicy $policy,
        HistoryReadBudget $budget,
    ): array {
        $attempts = array_map(static function (array $work): PolicyAttempt {
            $date = $work['credit_type'] === 'institutional' ? ($work['academic_on'] ?? null) : null;
            if ($date !== null && ($work['section_version_id'] ?? null) !== null) {
                throw new CorruptHistoryException();
            }
            return PolicyAttempt::fromAcademicWork($work, $date);
        }, array_values(array_filter($inputs->items, static fn (array $work): bool =>
            ($work['basis'] ?? null) !== 'audit')));
        if (
            $policy->gpa !== RepeatGpaPolicy::LatestEligible ||
            $policy->attemptOrder !== RepeatAttemptOrder::AcademicPeriod
        ) {
            return $attempts;
        }
        $competing = [];
        foreach ($attempts as $a) {
            if (
                $a->grade !== null &&
                $a->grade->facts["counts_gpa"] &&
                $a->attemptedMilli > 0 &&
                !in_array($a->status, ["D", "V"], true) &&
                $policy->gradeScaleVersion !== null &&
                $policy->acceptsGradingPublication($a->grade->facts["scale_version_id"]) &&
                !($a->origin === "transfer" && $policy->transferGpa !== TransferGpaPolicy::IncludeEligible)
            ) {
                $competing[$a->courseId->value][] = $a;
            }
        }
        $work = array_column($inputs->items, null, "id");
        $sources = array_column($inputs->references, null, "credit_id");
        $references = [];
        $selected = [];
        foreach ($competing as $course) {
            if (count($course) < 2) {
                continue;
            }
            foreach ($course as $a) {
                $item = $work[$a->id->value];
                $version = $item["section_version_id"];
                if ($a->origin !== "institutional" || $version === null) {
                    continue;
                }
                $section = $sources[$a->id->value]["section_id"] ?? null;
                if (!is_string($section) || !is_string($version)) {
                    throw new CorruptHistoryException();
                }
                $references[] = ["section_id" => $section, "version_id" => $version];
                $selected[$a->id->value] = ["section_id" => $section, "version_id" => $version];
            }
        }
        $periods = $this->sections->periods($references, $budget);
        foreach ($attempts as $i => $a) {
            if (!isset($selected[$a->id->value])) {
                continue;
            }
            $reference = $selected[$a->id->value];
            $period = $periods[$reference["section_id"]][$reference["version_id"]];
            $item = $work[$a->id->value];
            if (
                $period["course_id"] !== ($item["registration_course_id"] ?? $a->courseId->value) ||
                $period["term_id"] !== ($item["registration_term_id"] ?? $item["term_id"]) ||
                $period["course_version_id"] !== ($item["registration_course_version_id"] ?? $item["course_version_id"])
            ) {
                throw new CorruptHistoryException();
            }
            $attempts[$i] = PolicyAttempt::fromAcademicWork($item, $period["starts_on"]);
        }
        return $attempts;
    }

    /**
     * Recorded periods of the work that required course sequences compare, read only when a group has one.
     * Institutional work uses its retained section's instructional period and term; work recorded without a
     * section uses its retained academic date and actual completion. A transfer award uses its source period
     * start and actual completion. A missing date stays null so the sequence remains in review.
     * @param array<string,mixed> $requirements
     * @param array<string,mixed> $effective
     * @return array<string,array{term_id:?string,starts_on:?string,ends_on:?string}>
     */
    public function sequencePeriods(
        AcademicInputSet $inputs,
        array $requirements,
        array $effective,
        HistoryReadBudget $budget,
    ): array {
        $courses = [];
        foreach ($requirements['group_details'] ?? [] as $group) {
            foreach ($group['definition']['sequences'] ?? [] as $sequence) {
                foreach ([$sequence['first_course_id'], $sequence['then_course_id']] as $course) {
                    $courses[$course] = true;
                    $replacement = $effective['substitutions'][$course]['course_id'] ?? null;
                    if (is_string($replacement)) {
                        $courses[$replacement] = true;
                    }
                }
            }
        }
        if ($courses === []) {
            return [];
        }
        $sources = array_column($inputs->references, null, 'credit_id');
        $references = [];
        $selected = [];
        $result = [];
        foreach ($inputs->items as $item) {
            if (!isset($courses[$item['course_id']]) || ($item['basis'] ?? null) === 'audit') {
                continue;
            }
            if ($item['credit_type'] === 'transfer') {
                $result[$item['id']] = [
                    'term_id' => null,
                    'starts_on' => $item['academic_on'] ?? null,
                    'ends_on' => $item['completed_on'] ?? null,
                ];
                continue;
            }
            $version = $item['section_version_id'] ?? null;
            if ($version === null) {
                $result[$item['id']] = [
                    'term_id' => $item['registration_term_id'] ?? $item['term_id'] ?? null,
                    'starts_on' => $item['academic_on'] ?? null,
                    'ends_on' => $item['completed_on'] ?? null,
                ];
                continue;
            }
            $section = $sources[$item['id']]['section_id'] ?? null;
            if (!is_string($section) || !is_string($version)) {
                throw new CorruptHistoryException();
            }
            $references[] = ['section_id' => $section, 'version_id' => $version];
            $selected[$item['id']] = ['section_id' => $section, 'version_id' => $version, 'item' => $item];
        }
        $periods = $references === [] ? [] : $this->sections->periods($references, $budget);
        foreach ($selected as $id => $reference) {
            $period = $periods[$reference['section_id']][$reference['version_id']]
            ?? throw new CorruptHistoryException();
            $item = $reference['item'];
            if (
                $period['course_id'] !== ($item['registration_course_id'] ?? $item['course_id']) ||
                $period['term_id'] !== ($item['registration_term_id'] ?? $item['term_id'])
            ) {
                throw new CorruptHistoryException();
            }
            $result[$id] = [
                'term_id' => $period['term_id'],
                'starts_on' => $period['starts_on'],
                'ends_on' => $period['ends_on'],
            ];
        }
        return $result;
    }
}
