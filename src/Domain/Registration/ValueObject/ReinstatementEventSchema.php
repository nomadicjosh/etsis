<?php

declare(strict_types=1);

namespace Domain\Registration\ValueObject;

use Domain\Shared\ValueObject\EntityId;
use Domain\Shared\ValueObject\DerivedIdentity;
use InvalidArgumentException;

final class ReinstatementEventSchema
{
    public const array ENROLLMENT = [
        "decision_id",
        "operation_id",
        "previous_decision_id",
        "status",
        "status_at",
        "enrollment_version",
        "academic_credit_id",
        "academic_version",
        "revision",
        "intent",
        "eligibility",
        "seat",
    ];
    public const array ACADEMIC = [
        "decision_id",
        "operation_id",
        "previous_decision_id",
        "enrollment_id",
    ];
    public static function validate(array $p, bool $academic): void
    {
        $keys = $academic ? self::ACADEMIC : self::ENROLLMENT;
        if ($academic && array_key_exists('ceu_preservation', $p)) {
            if (!is_array($p['ceu_preservation'])) {
                throw new InvalidArgumentException(
                    \Codefy\Framework\Helpers\trans('Retain the verified CEU preservation facts.'),
                );
            }
            new \Domain\AcademicRecord\ValueObject\ReinstatementCeuPreservation($p['ceu_preservation']);
            $keys[] = 'ceu_preservation';
        }
        if ($academic && array_key_exists('registered_credit_restoration', $p)) {
            if (!is_array($p['registered_credit_restoration'])) {
                throw new InvalidArgumentException(
                    \Codefy\Framework\Helpers\trans('Retain verified registered-credit restoration facts.')
                );
            }
            new \Domain\AcademicRecord\ValueObject\RegisteredCreditRestoration($p['registered_credit_restoration']);
            $keys[] = 'registered_credit_restoration';
        }
        if (count($p) !== count($keys) || array_diff(array_keys($p), $keys) !== []) {
            throw new InvalidArgumentException("Provide complete reinstatement facts.");
        }
        foreach (
            [
                "decision_id",
                "operation_id",
                "previous_decision_id",
                $academic ? "enrollment_id" : "academic_credit_id",
            ] as $key
        ) {
            new EntityId($p[$key]);
        }
        $operation = new EntityId($p["operation_id"]);
        if (
            DerivedIdentity::from(
                $operation,
                $academic ? "reinstatement.credit" : "reinstatement.enrollment",
            )->value !== $p["decision_id"]
        ) {
            throw new InvalidArgumentException("Use the accepted reinstatement identity.");
        }
        if ($academic) {
            return;
        }
        if (
            !in_array($p["status"], ["A", "N"], true) ||
            !is_int($p["enrollment_version"]) ||
            $p["enrollment_version"] < 2 ||
            $p["enrollment_version"] > 2147483646 ||
            !is_int($p["academic_version"]) ||
            $p["academic_version"] < 2 ||
            $p["academic_version"] > 2147483646 ||
            !is_string($p["revision"]) ||
            preg_match('/^[a-f0-9]{64}$/D', $p["revision"]) !== 1 ||
            !is_string($p["intent"]) ||
            preg_match('/^[a-f0-9]{64}$/D', $p["intent"]) !== 1
        ) {
            throw new InvalidArgumentException(
                "Use exact reinstatement versions and review references.",
            );
        }
        EnrollmentFacts::timestamp($p["status_at"]);
        EnrollmentEventSchema::eligibility($p["eligibility"]);
        if ($p["eligibility"]["by_staff"] !== true) {
            throw new InvalidArgumentException("Retain a reviewed registrar decision.");
        }
        EnrollmentEventSchema::seat($p["seat"], 1);
    }
    public static function evidence(array $value, array $payload): void
    {
        $required = ["prerequisite_evidence", "schedule_evidence"];
        $allowed = [
            ...$required,
            "corequisite_evidence",
            "graduate_course_evidence",
            'program_campus_evidence',
            "registration_window",
            "section_version_id",
            "auditing_policy",
            'offering_review',
        ];
        if (
            array_diff($required, array_keys($value)) !== [] ||
            array_diff(array_keys($value), $allowed) !== []
        ) {
            throw new InvalidArgumentException(
                "Retain complete bounded reinstatement eligibility evidence.",
            );
        }
        $prerequisites = PrerequisiteDecision::fromRetained($value["prerequisite_evidence"]);
        $schedule = new RegistrationScheduleDecision($value["schedule_evidence"]);
        if (array_key_exists('offering_review', $value)) {
            if (!is_array($value['offering_review'])) {
                throw new InvalidArgumentException(\Codefy\Framework\Helpers\trans(
                    'Retain complete reinstatement offering review.'
                ));
            }
            $offering = new ReinstatementOfferingReview($value['offering_review']);
            if (
                $offering->facts['current']['capacity'] !== $payload['seat']['capacity']
                || $offering->currentPublication() !== ($value['section_version_id'] ?? null)
            ) {
                throw new InvalidArgumentException(\Codefy\Framework\Helpers\trans(
                    'Retain the reviewed current seat capacity.'
                ));
            }
        }
        if (
            $schedule->blocked() ||
            $prerequisites->required !== $payload["eligibility"]["required_course_ids"] ||
            ($prerequisites->groups?->hasRecency() &&
                ($prerequisites->completionAnchor['section_version_id'] ?? null)
                    !== ($value['section_version_id'] ?? null))
        ) {
            throw new InvalidArgumentException("Retain met reinstatement requirements.");
        }
        if (array_key_exists('auditing_policy', $value)) {
            CourseAuditing::from($value['auditing_policy']);
            if (!isset($value['section_version_id'])) {
                throw new InvalidArgumentException('Retain the published audit policy.');
            }
        }
        if (isset($value['graduate_course_evidence'])) {
            new GraduateEnrollmentEvidence($value['graduate_course_evidence']);
        }
        if (array_key_exists('program_campus_evidence', $value)) {
            if (!is_array($value['program_campus_evidence'])) {
                throw new InvalidArgumentException('Retain complete program campus evidence.');
            }
            new ProgramCampusEvidence($value['program_campus_evidence']);
        }
        if (isset($value["corequisite_evidence"])) {
            CoRequisiteDecision::fromRetained($value["corequisite_evidence"]);
        }
        if (isset($value["registration_window"])) {
            RegistrationWindowDefinition::reference($value["registration_window"]);
        }
        if (isset($value["section_version_id"])) {
            new EntityId($value["section_version_id"]);
        }
    }
}
