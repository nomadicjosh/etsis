<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Catalog\ValueObject\PublishedCourseDefinition;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\EventSourcing\ProtectedEventCodec;
use Infrastructure\Persistence\SqlRecords;
use Domain\Catalog\ValueObject\ContinuingEducationUnits;
use Throwable;

/** Shared reconstructible course-version projection for verified section and transfer references. */
final readonly class SqlCourseVersionProjection
{
    public function __construct(private SqlRecords $sql)
    {
    }
    public function get(EntityId $version): PublishedCourseDefinition
    {
        try {
            $r = $this->sql->one("sis_course_versions", ["id" => $version->value]);
            $definition = [
                "code" => $r["code"],
                "title" => $r["title"],
                "credits_milli" => (int) $r["credits_milli"],
                "prerequisites" => json_decode($r["prerequisites"], true, 8, JSON_THROW_ON_ERROR),
            ];
            if ($r['continuing_education'] !== null) {
                $definition['continuing_education'] =
                ContinuingEducationUnits::stored($r['continuing_education'])->describe();
            }
            if ($r['credit_policy'] !== null) {
                $definition['credit_policy'] = \Domain\Catalog\ValueObject\CreditPolicy::stored(
                    $r['credit_policy'],
                )->describe();
            }
            if ((int) $r["schema_version"] !== 1) {
                throw new CorruptHistoryException();
            }
            if ($r['requirement_minimum'] !== null) {
                $minimum = filter_var($r['requirement_minimum'], FILTER_VALIDATE_INT);
                if ($minimum === false) {
                    throw new CorruptHistoryException();
                }
                $definition['prerequisite_requirement_minimum'] = $minimum;
            }
            if ($r['prerequisite_credit_origin'] !== null) {
                $definition['prerequisite_credit_origin'] = $r['prerequisite_credit_origin'];
            }
            if ($r['requirement_origins_json'] !== null) {
                if (!is_string($r['requirement_origins_json']) || strlen($r['requirement_origins_json']) > 2048) {
                    throw new CorruptHistoryException();
                }
                $definition['prerequisite_requirement_credit_origins'] = json_decode(
                    $r['requirement_origins_json'],
                    true,
                    4,
                    JSON_THROW_ON_ERROR,
                );
            }
            if ($r['completion_windows_json'] !== null) {
                if (!is_string($r['completion_windows_json']) || strlen($r['completion_windows_json']) > 16384) {
                    throw new CorruptHistoryException();
                }
                $definition['prerequisite_completion_windows'] = json_decode(
                    $r['completion_windows_json'],
                    true,
                    4,
                    JSON_THROW_ON_ERROR
                );
            }
            if ($r['equivalents_json'] !== null) {
                if (!is_string($r['equivalents_json']) || strlen($r['equivalents_json']) > 32768) {
                    throw new CorruptHistoryException();
                }
                $definition['prerequisite_equivalents'] = json_decode(
                    $r['equivalents_json'],
                    true,
                    4,
                    JSON_THROW_ON_ERROR
                );
            }
            if ($r['rule_json'] !== null) {
                if (!is_string($r['rule_json']) || strlen($r['rule_json']) > 16384) {
                    throw new CorruptHistoryException();
                }
                $definition['prerequisite_rule'] = json_decode($r['rule_json'], true, 16, JSON_THROW_ON_ERROR);
            }
            if ($r['prerequisite_groups'] !== null) {
                if (strlen($r['prerequisite_groups']) > 16384) {
                    throw new CorruptHistoryException();
                }
                $definition['prerequisite_groups'] = json_decode(
                    $r['prerequisite_groups'],
                    true,
                    8,
                    JSON_THROW_ON_ERROR
                );
            }
            if ($r['prerequisite_minimums'] !== null) {
                if (strlen($r['prerequisite_minimums']) > 2048) {
                    throw new CorruptHistoryException();
                }
                $definition['prerequisite_group_minimums'] = json_decode(
                    $r['prerequisite_minimums'],
                    true,
                    4,
                    JSON_THROW_ON_ERROR
                );
            }
            if ($r['prerequisite_grade_points'] !== null) {
                if (strlen($r['prerequisite_grade_points']) > 2048) {
                    throw new CorruptHistoryException();
                }
                $definition['prerequisite_grade_points_milli'] = json_decode(
                    $r['prerequisite_grade_points'],
                    true,
                    4,
                    JSON_THROW_ON_ERROR
                );
            }
            if ($r['corequisites'] !== null) {
                if (strlen($r['corequisites']) > 1024) {
                    throw new CorruptHistoryException();
                }
                $definition['corequisites'] = json_decode($r['corequisites'], true, 4, JSON_THROW_ON_ERROR);
            }
            if (
                !in_array($r['number_recorded'], [0, 1, '0', '1', true, false], true) ||
                (!(bool) $r['number_recorded'] && $r['course_number'] !== null)
            ) {
                throw new CorruptHistoryException();
            }
            if ((bool) $r['number_recorded']) {
                $definition['course_number'] = $r['course_number'];
            }
            $definition += ["transcript_title" => $r["transcript_title"], "description" => $r["description"]];
            $subject = $this->sql->rows("sis_course_version_subjects", ["id" => $r["id"]], 1)[0] ?? null;
            $definition["subject"] =
            $subject === null
            ? null
            : [
                        "id" => $subject["subject_id"],
                        "code" => $subject["code"],
                        "title" => $subject["title"],
                    ];
            $definition["classifications"] = $this->classifications(new EntityId($r["id"]));
            $published = PublishedCourseDefinition::fromPublication(new EntityId($r["course_id"]), [
                "version_id" => $r["id"],
                "definition" => $definition,
            ]);
            if ($published->definition->text->courseNumber !== $r['course_number']) {
                throw new CorruptHistoryException();
            }
            return $published;
        } catch (Throwable) {
            throw new CorruptHistoryException();
        }
    }
    private function retainSubject(PublishedCourseDefinition $definition): void
    {
        $old =
        $this->sql->rows("sis_course_version_subjects", ["id" => $definition->versionId->value], 1)[0] ??
        null;
        $s = $definition->definition->subject;
        if ($s === null) {
            if ($old !== null) {
                throw new CorruptHistoryException();
            }
            return;
        }
        $row = self::subjectRow($definition);
        if ($old === null) {
            $this->sql->insert("sis_course_version_subjects", $row);
        } elseif (ProtectedEventCodec::canonical($old) !== ProtectedEventCodec::canonical($row)) {
            throw new CorruptHistoryException();
        }
    }

    public static function subjectRow(PublishedCourseDefinition $definition): ?array
    {
        $s = $definition->definition->subject;
        if ($s === null) {
            return null;
        }
        return [
            "id" => $definition->versionId->value,
            "subject_id" => $s->id->value,
            "code" => $s->code,
            "title" => $s->title,
        ];
    }

    /** @return array<string, mixed> */
    private function classifications(EntityId $version): array
    {
        $row = $this->sql->one("sis_course_version_classes", ["id" => $version->value]);
        $values = [];
        foreach (\Domain\Catalog\Enum\ClassificationKind::courseKinds() as $kind) {
            $id = $row[$kind->value . "_id"];
            $code = $row[$kind->value . "_code"];
            $title = $row[$kind->value . "_title"];
            if ($id === null && ($code !== null || $title !== null)) {
                throw new CorruptHistoryException();
            }
            $values[$kind->value] = $id === null ? null : ["id" => $id, "code" => $code, "title" => $title];
        }
        return \Domain\Catalog\ValueObject\CourseClassifications::fromArray($values)->describe();
    }

    private function retainClassifications(PublishedCourseDefinition $definition): void
    {
        $row = self::classificationRow($definition);
        $old =
        $this->sql->rows("sis_course_version_classes", ["id" => $definition->versionId->value], 1)[0] ??
        null;
        if ($old === null) {
            $this->sql->insert("sis_course_version_classes", $row);
        } elseif (ProtectedEventCodec::canonical($old) !== ProtectedEventCodec::canonical($row)) {
            throw new CorruptHistoryException();
        }
    }

    public static function classificationRow(PublishedCourseDefinition $definition): array
    {
        $row = ["id" => $definition->versionId->value];
        foreach ($definition->definition->classifications->describe() as $kind => $value) {
            $row[$kind . "_id"] = $value["id"] ?? null;
            $row[$kind . "_code"] = $value["code"] ?? null;
            $row[$kind . "_title"] = $value["title"] ?? null;
        }
        return $row;
    }

    public static function versionRow(PublishedCourseDefinition $definition): array
    {
        $floors = $definition->definition->prerequisiteGroups?->minimumGradePointsMilli;
        $origins = $definition->definition->prerequisiteGroups?->requirementCreditOrigins;
        return [
            "id" => $definition->versionId->value,
            "course_id" => $definition->courseId->value,
            "schema_version" => 1,
            'prerequisite_credit_origin' => $definition->definition->prerequisiteGroups?->creditOrigin,
            'equivalents_json' => $definition->definition->prerequisiteGroups?->equivalents === null ? null
                : json_encode($definition->definition->prerequisiteGroups->equivalents, JSON_THROW_ON_ERROR),
            'completion_windows_json' => $definition->definition->prerequisiteGroups?->completionWindows === null
                ? null : json_encode(
                    $definition->definition->prerequisiteGroups->completionWindows,
                    JSON_THROW_ON_ERROR
                ),
            'requirement_origins_json' => $origins === null ? null : json_encode($origins, JSON_THROW_ON_ERROR),
            "requirement_minimum" => $definition->definition->prerequisiteGroups?->minimumRequirements,
            'rule_json' => $definition->definition->prerequisiteGroups?->rule === null ? null :
                json_encode($definition->definition->prerequisiteGroups->rule->definition, JSON_THROW_ON_ERROR),
            "code" => $definition->definition->code,
            "title" => $definition->definition->title,
            "credits_milli" => $definition->definition->creditsMilli,
            'continuing_education' => $definition->definition->continuingEducation === null ? null :
                json_encode($definition->definition->continuingEducation->describe(), JSON_THROW_ON_ERROR),
            'credit_policy' => $definition->definition->creditPolicy === null ? null :
                json_encode($definition->definition->creditPolicy->describe(), JSON_THROW_ON_ERROR),
            "transcript_title" => $definition->definition->text->transcriptTitle,
            "description" => $definition->definition->text->description,
            'course_number' => $definition->definition->text->courseNumber,
            'number_recorded' => (int) $definition->definition->text->courseNumberRecorded,
            "prerequisites" => json_encode($definition->definition->prerequisites, JSON_THROW_ON_ERROR),
            "corequisites" => $definition->definition->prerequisiteGroups?->corequisites === null ? null :
                json_encode($definition->definition->prerequisiteGroups->corequisites, JSON_THROW_ON_ERROR),
            "prerequisite_grade_points" => $floors === null ? null : json_encode($floors, JSON_THROW_ON_ERROR),
            "prerequisite_minimums" => $definition->definition->prerequisiteGroups?->minimums === null ? null :
                json_encode($definition->definition->prerequisiteGroups->minimums, JSON_THROW_ON_ERROR),
            "prerequisite_groups" => $definition->definition->prerequisiteGroups === null ? null :
                json_encode($definition->definition->prerequisiteGroups->groups, JSON_THROW_ON_ERROR),
        ];
    }

    public function retain(PublishedCourseDefinition $definition): void
    {
        $r = self::versionRow($definition);
        $old = $this->sql->rows("sis_course_versions", ["id" => $definition->versionId->value], 1)[0] ?? null;
        if ($old === null) {
            $this->sql->insert("sis_course_versions", $r);
        } else {
            $old["schema_version"] = (int) $old["schema_version"];
            $old['number_recorded'] = (int) $old['number_recorded'];
            $old["credits_milli"] = (int) $old["credits_milli"];
            if ($old['requirement_minimum'] !== null) {
                $minimum = filter_var($old['requirement_minimum'], FILTER_VALIDATE_INT);
                if ($minimum === false) {
                    throw new CorruptHistoryException();
                }
                $old['requirement_minimum'] = $minimum;
            }
            if (ProtectedEventCodec::canonical($old) !== ProtectedEventCodec::canonical($r)) {
                throw new CorruptHistoryException();
            }
        }
        $this->retainSubject($definition);
        $this->retainClassifications($definition);
    }
}
