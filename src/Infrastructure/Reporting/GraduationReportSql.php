<?php

declare(strict_types=1);

namespace Infrastructure\Reporting;

use Domain\Reporting\Exception\ReportProjectionIssue;
use Domain\Reporting\Exception\ReportProjectionUnavailableException;
use Infrastructure\Persistence\SqlRecords;

use function Codefy\Framework\Helpers\trans;

/** Indexed projection coverage checks; ordinary reports never scan protected event payloads. */
final readonly class GraduationReportSql
{
    public function __construct(private SqlRecords $sql)
    {
    }

    public function requireReady(): void
    {
        if (!$this->sql->tableExists('sis_graduation_report_index')) {
            self::unavailable();
        }
        $q = $this->sql->quote(...);
        $c = static fn(string $alias, string $field): string => $q($alias) . '.' . $q($field);
        $credentialFields = ['credential_id', 'awarded_on', 'credential_title', 'honors',
            'program_id', 'program_code', 'program_title', 'term_id', 'term_code'];
        $missingCredential = implode(' OR ', array_map(
            static fn(string $field): string => $c('r', $field) . ' IS NULL',
            $credentialFields,
        ));
        $unexpectedCredential = implode(' OR ', array_map(
            static fn(string $field): string => $c('r', $field) . ' IS NOT NULL',
            $credentialFields,
        ));
        $missing = $this->sql->fetch(
            'SELECT ' . $c('h', 'id') . ' FROM ' . $q('sis_history_streams') . ' h'
            . ' LEFT JOIN ' . $q('sis_graduation_cases') . ' g ON ' . $c('g', 'id') . ' = ' . $c('h', 'aggregate_id')
            . ' LEFT JOIN ' . $q('sis_graduation_report_index') . ' r ON ' . $c('r', 'id') . ' = ' . $c('g', 'id')
            . ' LEFT JOIN ' . $q('sis_student_programs') . ' p ON ' . $c('p', 'id') . ' = ' . $c('g', 'id')
            . ' LEFT JOIN ' . $q('sis_students') . ' s ON ' . $c('s', 'id') . ' = ' . $c('g', 'student_id')
            . ' WHERE ' . $c('h', 'stream_type') . ' = ? AND ('
            . $c('g', 'id') . ' IS NULL OR ' . $c('r', 'id') . ' IS NULL OR '
            . $c('p', 'id') . ' IS NULL OR ' . $c('s', 'id') . ' IS NULL OR '
            . $c('r', 'student_id') . ' <> ' . $c('g', 'student_id') . ' OR '
            . $c('r', 'student_id') . ' <> ' . $c('p', 'student_id') . ' OR '
            . $c('r', 'person_id') . ' <> ' . $c('s', 'person_id') . ' OR '
            . $c('r', 'position') . ' <> ' . $c('h', 'version') . ' OR '
            . $c('g', 'version') . ' <> ' . $c('h', 'version') . ' OR '
            . $c('r', 'head_hash') . ' <> ' . $c('h', 'head_hash') . ' OR '
            . $c('r', 'source_hash') . ' <> ' . $c('g', 'source_hash') . ' OR '
            . $c('r', 'ever_awarded') . ' NOT IN (0, 1) OR '
            . $c('r', 'status') . " NOT IN ('reviewed_eligible', 'reviewed_ineligible', 'conferred', 'revoked') OR ("
            . $c('r', 'status') . " = 'reviewed_eligible' AND " . $c('g', 'eligible') . ' <> 1) OR ('
            . $c('r', 'status') . " <> 'reviewed_eligible' AND " . $c('g', 'eligible') . ' <> 0) OR ('
            . $c('r', 'status') . " = 'conferred' AND (" . $c('r', 'ever_awarded') . ' <> 1 OR '
            . $missingCredential . ')) OR (' . $c('r', 'status') . " <> 'conferred' AND ("
            . $unexpectedCredential . ')) OR (' . $c('r', 'status') . " = 'revoked' AND "
            . $c('r', 'ever_awarded') . ' <> 1))',
            ['graduation'],
            1,
        );
        if ($missing !== []) {
            self::unavailable();
        }
        // Detect orphan headers/index rows as well as omitted projections under genuine streams.
        foreach (['sis_graduation_cases', 'sis_graduation_report_index'] as $table) {
            if (
                $this->sql->fetch('SELECT ' . $c('g', 'id') . ' FROM ' . $q($table) . ' g'
                . ' LEFT JOIN ' . $q('sis_history_streams') . ' h ON ' . $c('h', 'aggregate_id')
                . ' = ' . $c('g', 'id') . ' AND ' . $c('h', 'stream_type') . ' = ?'
                . ' WHERE ' . $c('h', 'id') . ' IS NULL', ['graduation'], 1) !== []
            ) {
                self::unavailable();
            }
        }
    }

    private static function unavailable(): never
    {
        throw new ReportProjectionUnavailableException(ReportProjectionIssue::Graduation, trans(
            'Graduation reporting needs reconciliation before this report can run. No partial result was returned. '
            . 'Ask a system administrator to verify the graduation reporting projection.',
        ));
    }
}
