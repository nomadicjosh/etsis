<?php

declare(strict_types=1);

namespace Infrastructure\Reporting;

/** One student per completed term census: the load recorded at the end of the census day, never today's load. */
final class CensusEnrollmentReportSchema
{
    public static function dataset(): array
    {
        $field = static fn(string $label, string $type, string $column): array => [
            'label' => $label,
            'type' => $type,
            'relation' => 'census',
            'column' => $column,
            'permissions' => [],
        ];
        $base = StudentStandingReportSchema::dataset();
        $relationships = $base['relationships'];
        $relationships['student']['parent'] = $relationships['pursuit']['parent'] = 'census';
        $fields = array_intersect_key(
            $base['fields'],
            array_flip(['student_id', 'institutional_id', 'full_name', 'given_name', 'family_name']),
        );
        return [
            'student_population' => true,
            // Published rows only: a census still being recorded stays in its staging table until it completes.
            'table' => 'sis_term_census_enrollments',
            'root' => 'census',
            'label' => 'Census enrollment',
            'description' =>
                'One row per student counted at a term’s census: registered credits, active registrations and ' .
                'load as they stood at the end of the census day. Later drops, adds and policy changes do not ' .
                'change these rows. Students with no active registration then are not listed.',
            'permissions' => ['sis:student:read'],
            'relationships' => $relationships,
            'fields' => [
                'term_code' => $field('Census term', 'string', 'term_code'),
                'census_on' => $field('Census date', 'date', 'census_on'),
                'program_code' => $field('Program code at the census', 'string', 'program_code'),
                'program_title' => $field('Program title at the census', 'string', 'program_title'),
                'census_status' => $field('Census status', 'string', 'status') + ['choices' => [
                    'counted' => 'Counted',
                    'needs_review' => 'Needs review',
                ]],
                'classification_code' => $field('Census load code', 'string', 'classification_code'),
                'classification_title' => $field('Census load label', 'string', 'classification_title'),
                'registered_credits' => $field('Census registered credits', 'double', 'credits_milli')
                    + ['scale' => 1000, 'root_metric' => true],
                'enrollment_count' => $field('Census active registrations', 'integer', 'enrollment_count')
                    + ['root_metric' => true],
                'policy_source' => $field('Census policy scope', 'string', 'policy_source') + ['choices' => [
                    'global' => 'Institution',
                    'program' => 'Program',
                    'not_configured' => 'Not configured',
                ]],
            ] + $fields,
        ];
    }
}
