<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Service;

use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\DegreeAudit\ValueObject\CourseMatchStatus;
use Domain\Registration\Waitlist\WaitlistPriorityFacts;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Repository\StudentRecordRepository;
use Domain\Student\Service\StudentPrimaryProgramLedger;

/**
 * Priority facts from the same verified readers students and advisors see: the current primary program,
 * its pursuit's retained-policy earned credits and its degree audit. Reads only; it records nothing.
 */
final readonly class WaitlistPriorityFactsReader implements WaitlistPriorityFacts
{
    public function __construct(
        private AdmissionsRepository $admissions,
        private StudentPrimaryProgramLedger $primary,
        private AcademicCalculationService $calculations,
        private DegreeProgressService $progress,
        private StudentRecordRepository $students,
    ) {
    }

    public function assess(EntityId $student, EntityId $course, array $facts): array
    {
        $selection = $this->primary->current($this->admissions->student($student));
        $assignment = is_string($selection["assignment_id"] ?? null) ? new EntityId($selection["assignment_id"]) : null;
        $result = [];
        if (in_array("program_id", $facts, true)) {
            $result["program_id"] = is_string($selection["program_id"] ?? null) ? $selection["program_id"] : null;
        }
        if (in_array("earned_credits_milli", $facts, true)) {
            $result["earned_credits_milli"] = $assignment === null ? null : $this->earned($student, $assignment);
        }
        if (in_array("needed_for_degree", $facts, true)) {
            [$needed, $version] = $assignment === null ? [null, null] : $this->needed($student, $assignment, $course);
            $result["needed_for_degree"] = $needed;
            $result["degree_requirements_version_id"] = $version;
        }
        return $result;
    }

    public function programLabels(array $programs): array
    {
        $labels = [];
        foreach (array_slice(array_values(array_unique($programs)), 0, 100) as $id) {
            try {
                $program = $this->students->program(new EntityId($id));
            } catch (RecordNotFoundException | \InvalidArgumentException | \TypeError | \ErrorException) {
                continue;
            }
            if (!is_string($program["code"] ?? null) || $program["code"] === "") {
                continue;
            }
            $labels[$id] = ["code" => $program["code"], "title" => (string) ($program["title"] ?? "")];
        }
        return $labels;
    }

    private function earned(EntityId $student, EntityId $assignment): ?int
    {
        $calculation = $this->calculations->preview($student, $assignment);
        $earned = $calculation["totals"]["earned_milli"] ?? null;
        return ($calculation["status"] ?? null) === "review" && is_int($earned) && $earned >= 0 ? $earned : null;
    }

    /** @return array{0:?bool,1:?string} Whether the course is still required, and the audited requirements. */
    private function needed(EntityId $student, EntityId $assignment, EntityId $course): array
    {
        $review = $this->progress->preview($student, $assignment);
        $version = $review["context"]["requirements_version_id"] ?? null;
        if (($review["status"] ?? null) !== "review" || !is_string($version)) {
            return [null, null];
        }
        try {
            new EntityId($version);
        } catch (\Throwable) {
            throw new CorruptHistoryException();
        }
        if (($review["allocation"]["outcome"] ?? null) === "feasible") {
            return [false, $version];
        }
        $usable = [CourseMatchStatus::InProgress->value, CourseMatchStatus::Candidate->value];
        foreach ($review["allocation"]["groups"] ?? [] as $group) {
            foreach ($group["course_review"] ?? [] as $target) {
                if (
                    !is_array($target) || ($target["course_id"] ?? null) !== $course->value
                    || !($target["required"] ?? false) || ($target["waived"] ?? false)
                    || ($target["placement"] ?? null) === "proposed"
                ) {
                    continue;
                }
                foreach ($target["attempts"] ?? [] as $attempt) {
                    if (in_array($attempt["status"] ?? null, $usable, true)) {
                        continue 2;
                    }
                }
                return [true, $version];
            }
        }
        return [false, $version];
    }
}
