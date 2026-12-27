<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\ValueObject;

use Domain\Portal\ValueObject\StudentDegreeProgress;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\ValueObject\EntityId;

/** A reviewed observation, not a credential decision. Frozen basis never enters ordinary responses. */
final readonly class DegreeProgressSnapshot implements \JsonSerializable
{
    public const int MAX_BYTES = 262144;
    public const string SHORTAGE_SEARCH = 'bounded_subsets';
    public const string SAVED_RULE_EVIDENCE = 'candidate_relevance';

    public function __construct(#[\SensitiveParameter] public array $data)
    {
        $keys = [
            "student_id",
            "pursuit_id",
            "as_of_date",
            "sharing",
            "context_hash",
            "adjustment_version",
            "components",
            "inputs",
            "source_references",
            "result",
        ];
        if (array_key_exists('shortage_search', $data)) {
            if ($data['shortage_search'] !== self::SHORTAGE_SEARCH) {
                throw new CorruptHistoryException();
            }
            $keys[] = 'shortage_search';
        }
        if (array_key_exists('saved_rule_evidence', $data)) {
            if ($data['saved_rule_evidence'] !== self::SAVED_RULE_EVIDENCE) {
                throw new CorruptHistoryException();
            }
            $keys[] = 'saved_rule_evidence';
        }
        if (
            count($data) !== count($keys) ||
            array_diff(array_keys($data), $keys) !== [] ||
            strlen(json_encode($data, JSON_THROW_ON_ERROR)) > self::MAX_BYTES
        ) {
            throw new CorruptHistoryException();
        }
        new EntityId($data["student_id"]);
        new EntityId($data["pursuit_id"]);
        $date = is_string($data["as_of_date"])
        ? \DateTimeImmutable::createFromFormat("!Y-m-d", $data["as_of_date"])
        : false;
        if (
            $date === false ||
            $date->format("Y-m-d") !== $data["as_of_date"] ||
            !in_array($data["sharing"], ["one_component", "multiple_components"], true) ||
            !is_string($data["context_hash"]) ||
            preg_match('/^[a-f0-9]{64}$/D', $data["context_hash"]) !== 1 ||
            !is_int($data["adjustment_version"]) ||
            $data["adjustment_version"] < 0 ||
            !is_array($data["components"]) ||
            !array_is_list($data["components"]) ||
            count($data["components"]) < 1 ||
            count($data["components"]) > 25 ||
            !is_array($data["inputs"]) ||
            !array_is_list($data["inputs"]) ||
            count($data["inputs"]) > 200 ||
            !is_array($data["source_references"]) ||
            !array_is_list($data["source_references"]) ||
            count($data["source_references"]) > 2000 ||
            ($data["result"]["status"] ?? null) !== "review" ||
            count($data["result"]["components"] ?? []) !== count($data["components"]) ||
            ($data["result"]["current_record_count"] ?? null) !== count($data["inputs"]) ||
            ($data["result"]["sharing"] ?? null) !== $data["sharing"]
        ) {
            throw new CorruptHistoryException();
        }
        $seen = [];
        foreach ($data["inputs"] as $input) {
            $attempt = PolicyAttempt::fromAcademicWork($input);
            if (isset($seen[$attempt->id->value])) {
                throw new CorruptHistoryException();
            }
            $seen[$attempt->id->value] = true;
        }
        foreach ($data["components"] as $i => $component) {
            if (
                !in_array($component["kind"] ?? null, ["degree", "specialization"], true) ||
                !is_array($component["effective"] ?? null) ||
                !is_array($component["requirements"] ?? null)
            ) {
                throw new CorruptHistoryException();
            }
            if (
                GroupWorkEligibility::requiresEvaluationDate($component["requirements"]) &&
                ($component["effective"]["evaluated_on"] ?? null) !== $data["as_of_date"]
            ) {
                throw new CorruptHistoryException();
            }
            new EntityId($component["requirements"]["version_id"]);
            if (
                $component["requirements"]["version_id"] !==
                ($data["result"]["components"][$i]["progress"]["context"][
                    "requirements_version_id"
                ] ??
                    null)
            ) {
                throw new CorruptHistoryException();
            }
        }
        new StudentDegreeProgress($data["result"]);
    }

    public function fingerprint(): string
    {
        return hash("sha256", json_encode(self::canonical($this->data), JSON_THROW_ON_ERROR));
    }

    /** No individual historical coursework, reasons, source IDs or raw grammar in ordinary readers. */
    public function summary(): array
    {
        $review = DegreeProgressDetails::combined(
            $this->data['result'],
            $this->data['components'],
            $this->data['inputs'],
        );
        $view = new StudentDegreeProgress($review)->describe();
        $components = [];
        foreach ($view["components"] as $component) {
            $p = $component["progress"];
            $groups = [];
            foreach ($p["allocation"]["groups"] as $group) {
                $waivers = count(array_filter(
                    $group['course_review'] ?? [],
                    static fn (array $row): bool => $row['waived'],
                ));
                $excluded = [];
                foreach ($group['course_review'] ?? [] as $target) {
                    foreach ($target['attempts'] as $attempt) {
                        $status = $attempt['status'];
                        if ($attempt['via_substitution'] && $status !== CourseMatchStatus::Candidate->value) {
                            $kind = $attempt['approval_kind'];
                            $excluded[$kind][$status] = ($excluded[$kind][$status] ?? 0) + 1;
                        }
                    }
                }
                $substitutions = count(array_filter(
                    $group['placements'],
                    static fn (array $row): bool => $row['via_substitution']
                        && !$row['via_course_publication_acceptance'],
                ));
                $publicationAcceptances = count(array_filter(
                    $group['placements'],
                    static fn (array $row): bool => $row['via_course_publication_acceptance'],
                ));
                $summary = array_intersect_key(
                    $group,
                    array_flip([
                        "name",
                        "requirement_type",
                        "requirement_origins",
                        "requirement_grade_floors",
                        "required_credits_milli",
                        "required_courses",
                        "minimum_grade_points_milli",
                        "average_gpa",
                        "credit_limits",
                        "sequences",
                        "minimum_reductions",
                        "work_eligibility",
                        "work_evaluation_context",
                        'work_eligibility_context',
                        "coverage",
                    ]),
                );
                if ($view['outcome'] === 'infeasible' && $group['gaps'] !== null) {
                    $summary['gaps'] = $group['gaps'];
                }
                if ($waivers > 0) {
                    $summary['waived_course_count'] = $waivers;
                }
                if ($excluded !== []) {
                    $summary['approval_check_reasons'] = $excluded;
                }
                if ($substitutions > 0) {
                    $summary['substitution_placement_count'] = $substitutions;
                }
                if ($publicationAcceptances > 0) {
                    $summary['course_publication_acceptance_count'] = $publicationAcceptances;
                }
                $groups[] = $summary;
            }
            $components[] = [
                "label" => $component["label"],
                "context" => $p["context"],
                "input_status" => $p["input_status"],
                "minimums" => $p["minimums"],
                "gpa" => $p["gpa"],
                "groups" => $groups,
            ];
        }
        return [
            "as_of_date" => $this->data["as_of_date"],
            "outcome" => $view["outcome"],
            "sharing" => $view["sharing"],
            "current_record_count" => $view["current_record_count"],
            "components" => $components,
            "unmet" => UnmetRequirements::fromSummary($view["outcome"], $components),
        ];
    }

    public function matchesResult(#[\SensitiveParameter] array $result): bool
    {
        return self::canonical($this->data["result"]) === self::canonical($result);
    }

    /** Reproduce the evidence and shortage methods used when the review was accepted. */
    public function reproductionComponents(): array
    {
        $components = $this->data['components'];
        $originalEvidence = !isset($this->data['saved_rule_evidence']);
        foreach ($components as &$component) {
            $component['effective']['reproduce_four_group_limit'] = !isset($this->data['shortage_search']);
            $component['effective']['reproduce_original_saved_rule_evidence'] = $originalEvidence;
        }
        unset($component);
        return $components;
    }

    public function jsonSerialize(): array
    {
        return $this->summary();
    }

    public function __debugInfo(): array
    {
        return ["snapshot" => "[protected progress basis]"];
    }

    private static function canonical(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }
        if (!array_is_list($value)) {
            ksort($value, SORT_STRING);
        }
        return array_map(self::canonical(...), $value);
    }
}
