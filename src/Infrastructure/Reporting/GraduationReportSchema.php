<?php

declare(strict_types=1);

namespace Infrastructure\Reporting;

use function Codefy\Framework\Helpers\trans;

/** Current recorded decisions only. Eligibility, conferral and program closure stay distinct. */
final class GraduationReportSchema
{
    public static function extend(array $datasets): array
    {
        foreach ($datasets as &$dataset) {
            if ($dataset['root'] !== 'student' && !isset($dataset['relationships']['student'])) {
                continue;
            }
            $dataset['relationships']['graduation'] = [
                'table' => 'sis_graduation_report_index', 'parent' => 'student',
                'left' => 'id', 'right' => 'student_id', 'many' => true,
                'label' => trans('Recorded graduation decisions'), 'permissions' => ['sis:graduation:review'],
                'projection' => 'graduation_facts',
            ];
            foreach (self::fields() as $name => $field) {
                $dataset['fields']['graduation_' . $name] = $field;
            }
        }
        unset($dataset);
        $field = static fn(string $label, string $type, string $relation, string $column): array => [
            'label' => $label, 'type' => $type, 'relation' => $relation, 'column' => $column, 'permissions' => [],
        ];
        $join = static fn(string $table, string $parent, string $left, string $right, string $label): array => [
            'table' => $table, 'parent' => $parent, 'left' => $left, 'right' => $right,
            'label' => $label, 'permissions' => [],
        ];
        $datasets['graduation'] = [
            'id' => 'graduation', 'table' => 'sis_graduation_report_index', 'root' => 'graduation',
            'student_population' => true, 'graduation_facts' => true,
            'label' => trans('Recorded graduation decisions'),
            'description' => trans('One current recorded decision per program pursuit. Eligibility is not conferral. '
                . 'Credential fields describe only a current conferred credential; a closed pursuit alone '
                . 'proves no award. Student names and pursuit status are current labels.'),
            'permissions' => ['sis:student:read', 'sis:graduation:review'],
            'relationships' => [
                'student' => $join('sis_students', 'graduation', 'student_id', 'id', trans('Student records')),
                'person' => $join('sis_persons', 'student', 'person_id', 'id', trans('Current student names')),
                'identity' => $join('sis_person_identifiers', 'person', 'id', 'person_id', trans('Institutional IDs')),
                'pursuit' => $join('sis_student_programs', 'graduation', 'id', 'id', trans('Program pursuits')),
            ],
            'fields' => self::fields() + [
                'student_id' => $field(trans('Student reference'), 'string', 'student', 'id'),
                'institutional_id' => $field(
                    trans('Current institutional ID'),
                    'string',
                    'identity',
                    'institutional_id',
                ),
                'full_name' => $field(trans('Current student full name'), 'string', 'person', 'given_name')
                    + ['expression' => 'full_name'],
                'given_name' => $field(trans('Current given name'), 'string', 'person', 'given_name'),
                'family_name' => $field(trans('Current family name'), 'string', 'person', 'family_name'),
                'pursuit_status' => $field(trans('Current program pursuit status'), 'string', 'pursuit', 'status'),
            ],
        ];
        return $datasets;
    }

    private static function fields(): array
    {
        $fields = [];
        foreach (
            [
            'pursuit_id' => [trans('Graduation pursuit reference'), 'string', 'id'],
            'status' => [trans('Recorded graduation status'), 'string', 'status'],
            'ever_awarded' => [trans('Credential previously or currently conferred'), 'boolean', 'ever_awarded'],
            'credential_id' => [trans('Current credential reference'), 'string', 'credential_id'],
            'awarded_on' => [trans('Current credential award date'), 'date', 'awarded_on'],
            'credential_title' => [trans('Current credential title'), 'string', 'credential_title'],
            'honors' => [trans('Current credential honors'), 'string', 'honors'],
            'program_id' => [trans('Credential program reference'), 'string', 'program_id'],
            'program_code' => [trans('Retained credential program code'), 'string', 'program_code'],
            'program_title' => [trans('Retained credential program title'), 'string', 'program_title'],
            'term_id' => [trans('Credential term reference'), 'string', 'term_id'],
            'term_code' => [trans('Retained credential term code'), 'string', 'term_code'],
            ] as $name => [$label, $type, $column]
        ) {
            $fields[$name] = ['label' => $label, 'type' => $type, 'relation' => 'graduation',
                'column' => $column, 'permissions' => []];
        }
        $fields['status']['choices'] = [
            'reviewed_eligible' => trans('Reviewed eligible'), 'reviewed_ineligible' => trans('Reviewed ineligible'),
            'conferred' => trans('Conferred'), 'revoked' => trans('Revoked'),
        ];
        $fields['awarded_on']['date_storage'] = 'iso';
        return $fields;
    }
}
