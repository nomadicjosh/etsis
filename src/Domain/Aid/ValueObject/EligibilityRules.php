<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** A documented general review. Program-specific packaging and funds remain separate decisions. */
final class EligibilityRules
{
    public const array CHECKS = [
        'institution_program', 'education', 'citizenship', 'identity',
        'aid_history', 'certifications', 'sap_qualification', 'other_conditions',
    ];
    public const array FINDINGS = ['unknown', 'satisfied', 'not_satisfied', 'documented_exception'];

    private const array PUBLICATIONS = [
        2026 => ['edition' => 'fsa-2026-2027-general-2026-11-30', 'reviewed_on' => '2026-11-30',
            'references' => [
                'https://www.ecfr.gov/current/title-34/section-668.32',
                'https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol1',
            ]],
        2027 => ['edition' => 'fsa-2027-2028-general-2026-12-02', 'reviewed_on' => '2026-12-02',
            'references' => [
                'https://www.ecfr.gov/current/title-34/section-668.32',
                'https://www.ecfr.gov/current/title-34/section-668.34',
                'https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2027-2028/' .
                    'application-and-verification-guide',
                'https://www.govinfo.gov/content/pkg/FR-2026-05-19/html/2026-10013.htm',
            ]],
    ];

    public static function years(): array
    {
        return array_reverse(array_keys(self::PUBLICATIONS));
    }

    public static function catalog(int $year): array
    {
        $publication = self::PUBLICATIONS[$year] ?? throw new \InvalidArgumentException(trans(
            'No reviewed general eligibility rules exist for this award year.'
        ));
        return [
            'year' => $year,
            'edition' => $publication['edition'],
            'reviewed_on' => $publication['reviewed_on'],
            'requirements' => [
                'institution_program' => trans('Eligible institution, program and regular-student enrollment'),
                'education' => trans('Educational qualification or documented eligible pathway'),
                'citizenship' => trans('Citizenship or eligible-noncitizen requirements'),
                'identity' => $year === 2027
                    ? trans('Identity, applicable fraud holds and Social Security number or agency matching')
                    : trans('Identity and applicable Social Security number matching'),
                'aid_history' => trans('Federal aid history and applicable restrictions'),
                'certifications' => trans('Required certifications and application requirements'),
                'sap_qualification' => trans('Complete federal SAP and institutional notice qualification'),
                'other_conditions' => trans('Other applicable general requirements and special circumstances'),
            ],
            'references' => $publication['references'],
        ];
    }

    public static function date(#[\SensitiveParameter] mixed $value): void
    {
        $date = is_string($value) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new \InvalidArgumentException(trans('Use a valid actual review date.'));
        }
    }

    public static function findings(array $findings, string $reviewedOn, array $checks = self::CHECKS): void
    {
        LedgerSchema::keys($findings, $checks);
        foreach ($findings as $finding) {
            LedgerSchema::keys($finding, ['status', 'reviewed_on', 'reference']);
            if (!in_array($finding['status'], self::FINDINGS, true)) {
                throw new \InvalidArgumentException();
            }
            if ($finding['status'] === 'unknown') {
                if ($finding['reviewed_on'] !== null || $finding['reference'] !== null) {
                    throw new \InvalidArgumentException(trans(
                        'Unreviewed findings cannot claim evidence or a review date.'
                    ));
                }
                continue;
            }
            self::date($finding['reviewed_on']);
            SapRules::text($finding['reference'], 200);
            if ($finding['reviewed_on'] > $reviewedOn) {
                throw new \InvalidArgumentException(trans('Record an actual completed review, not a future finding.'));
            }
        }
    }

    public static function blockers(array $definition): array
    {
        $blocked = [];
        foreach ($definition['findings'] as $code => $finding) {
            if (!in_array($finding['status'], ['satisfied', 'documented_exception'], true)) {
                $blocked[] = $code;
            }
        }
        $sources = $definition['sources'];
        if ($sources['pursuit']['status'] !== 'active') {
            $blocked[] = 'pursuit';
        }
        if ($sources['isir']['disposition'] !== 'reviewed' || !$sources['isir']['intake_ready']) {
            $blocked[] = 'isir';
        }
        $sap = $sources['sap'];
        if (
            $sap === null || !$sap['current'] || $sap['notice_pending'] ||
            !in_array($sap['outcome'], ['satisfactory', 'warning', 'probation', 'plan'], true) ||
            $sap['period']['starts_on'] > $definition['period']['starts_on'] ||
            $sap['period']['ends_on'] < $definition['period']['ends_on'] ||
            ($sap['plan_required'] && !$sap['plan_active'])
        ) {
            $blocked[] = 'sap';
        }
        return $blocked;
    }

    public static function validate(#[\SensitiveParameter] array $definition): void
    {
        LedgerSchema::keys($definition, [
            'student_id', 'person_id', 'pursuit_id', 'year', 'program', 'period', 'rules',
            'findings', 'sources', 'outcome', 'reviewed_on', 'owner_message', 'voided', 'action_on', 'qualified',
            ...(array_key_exists('pell_review', $definition) ? ['pell_review'] : []),
        ]);
        foreach (['student_id', 'person_id', 'pursuit_id'] as $key) {
            new EntityId($definition[$key]);
        }
        $year = $definition['year'];
        if (
            !is_int($year) || $year < 2000 || $year > 2200 || !is_bool($definition['voided']) ||
            $definition['qualified'] !== true
        ) {
            throw new \InvalidArgumentException();
        }
        self::date($definition['reviewed_on']);
        self::date($definition['action_on']);
        if ($definition['action_on'] < $definition['reviewed_on']) {
            throw new \InvalidArgumentException();
        }
        LedgerSchema::keys($definition['program'], ['id', 'code', 'title']);
        new EntityId($definition['program']['id']);
        SapRules::text($definition['program']['code'], 191);
        SapRules::text($definition['program']['title'], 191);
        LedgerSchema::keys($definition['period'], ['id', 'code', 'starts_on', 'ends_on']);
        new EntityId($definition['period']['id']);
        foreach (['code'] as $key) {
            SapRules::text($definition['period'][$key], 191);
        }
        foreach (['starts_on', 'ends_on'] as $key) {
            self::date($definition['period'][$key]);
        }
        if (
            $definition['period']['starts_on'] > $definition['period']['ends_on'] ||
            $definition['period']['starts_on'] < $year . '-07-01' ||
            $definition['period']['ends_on'] > ($year + 1) . '-06-30'
        ) {
            throw new \InvalidArgumentException(trans(
                'Choose an actual term wholly within the selected award year.'
            ));
        }
        $rules = $definition['rules'];
        LedgerSchema::keys($rules, ['year', 'edition', 'reviewed_on', 'requirements', 'references']);
        LedgerSchema::keys($rules['requirements'], self::CHECKS);
        self::date($rules['reviewed_on']);
        SapRules::text($rules['edition'], 100);
        foreach ($rules['requirements'] as $label) {
            SapRules::text($label, 200);
        }
        if ($rules['year'] !== $year || $rules['reviewed_on'] > $definition['reviewed_on']) {
            throw new \InvalidArgumentException();
        }
        if (
            !is_array($rules['references']) || !array_is_list($rules['references']) ||
            count($rules['references']) > 5
        ) {
            throw new \InvalidArgumentException();
        }
        foreach ($rules['references'] as $reference) {
            SapRules::text($reference, 300);
        }
        self::findings($definition['findings'], $definition['reviewed_on']);
        SapRules::text($definition['owner_message'], 1000, multiline: true);
        LedgerSchema::keys($definition['sources'], ['pursuit', 'identity_version', 'isir', 'sap']);
        $pursuit = $definition['sources']['pursuit'];
        LedgerSchema::keys($pursuit, [
            'assignment_id', 'program_id', 'entry_term_id', 'status', 'stream_version',
            'earlier_history_unknown', 'source', 'cohort', 'cohort_version',
        ]);
        new EntityId($pursuit['entry_term_id']);
        if (
            $pursuit['assignment_id'] !== $definition['pursuit_id'] ||
            $pursuit['program_id'] !== $definition['program']['id'] ||
            !in_array($pursuit['status'], ['active', 'closed'], true) ||
            !is_int($pursuit['stream_version']) || $pursuit['stream_version'] < 0 ||
            !is_bool($pursuit['earlier_history_unknown']) ||
            ($pursuit['source'] !== null && !is_array($pursuit['source'])) ||
            ($pursuit['cohort'] !== null && !is_array($pursuit['cohort'])) ||
            ($pursuit['cohort_version'] !== null &&
                (!is_int($pursuit['cohort_version']) || $pursuit['cohort_version'] < 1)) ||
            ($definition['sources']['identity_version'] !== null &&
                (!is_int($definition['sources']['identity_version']) || $definition['sources']['identity_version'] < 0))
        ) {
            throw new \InvalidArgumentException();
        }
        self::isirSource($definition['sources']['isir'], $definition);
        $sap = $definition['sources']['sap'];
        if ($sap !== null) {
            LedgerSchema::keys($sap, [
                'id', 'version', 'event_id', 'student_id', 'pursuit_id', 'outcome', 'period',
                'current', 'notice_pending', 'plan_required', 'plan_active', 'assessment',
            ]);
            foreach (['id', 'event_id', 'student_id', 'pursuit_id'] as $key) {
                new EntityId($sap[$key]);
            }
            LedgerSchema::keys($sap['assessment'], ['id', 'version', 'event_id']);
            new EntityId($sap['assessment']['id']);
            new EntityId($sap['assessment']['event_id']);
            LedgerSchema::keys($sap['period'], ['starts_on', 'ends_on']);
            self::date($sap['period']['starts_on']);
            self::date($sap['period']['ends_on']);
            if (
                !is_int($sap['version']) || $sap['version'] < 1 || $sap['version'] > 128 ||
                !is_int($sap['assessment']['version']) || $sap['assessment']['version'] < 1 ||
                $sap['student_id'] !== $definition['student_id'] || $sap['pursuit_id'] !== $definition['pursuit_id'] ||
                !is_bool($sap['current']) || !is_bool($sap['notice_pending']) ||
                !is_bool($sap['plan_required']) || !is_bool($sap['plan_active']) ||
                !in_array($sap['outcome'], [
                    'satisfactory', 'warning', 'ineligible', 'probation', 'plan', 'plan_pending',
                    'plan_completed', 'voided',
                ], true) || $sap['period']['starts_on'] > $sap['period']['ends_on']
            ) {
                throw new \InvalidArgumentException();
            }
        }
        if (!in_array($definition['outcome'], ['clear', 'follow_up'], true)) {
            throw new \InvalidArgumentException();
        }
        if (!$definition['voided'] && $definition['outcome'] === 'clear' && self::blockers($definition) !== []) {
            throw new \InvalidArgumentException(trans(
                'Resolve every finding, current ISIR, SAP and notice requirement first.'
            ));
        }
        if (($definition['pell_review'] ?? null) !== null) {
            PellReview::validate($definition['pell_review'], $definition);
        }
    }

    public static function isirSource(array $source, array $definition): void
    {
        $year = $definition['year'];
        LedgerSchema::keys($source, [
            'id', 'version', 'event_id', 'source_hash', 'person_id', 'year', 'number',
            'intake_ready', 'disposition', 'coordination',
        ]);
        foreach (['id', 'event_id', 'person_id'] as $key) {
            new EntityId($source[$key]);
        }
        IsirCoordinationSnapshot::schema($source['coordination']);
        if (
            $source['person_id'] !== $definition['person_id'] || $source['year'] !== $year ||
            !is_int($source['version']) || $source['version'] < 1 || $source['version'] > 300 ||
            !is_int($source['number']) || $source['number'] < 1 || $source['number'] > 99 ||
            !is_bool($source['intake_ready']) || !is_string($source['source_hash']) ||
            preg_match('/^[a-f0-9]{64}$/D', $source['source_hash']) !== 1 ||
            !in_array($source['disposition'], ['pending', 'reviewed', 'needs_followup', 'excluded'], true) ||
            $source['coordination']['target_id'] !== $source['id'] ||
            $source['coordination']['person_id'] !== $source['person_id']
        ) {
            throw new \InvalidArgumentException();
        }
    }

    public static function transition(#[\SensitiveParameter] ?array $before, #[\SensitiveParameter] array $after): void
    {
        self::validate($after);
        if ($before === null) {
            if ($after['voided']) {
                throw new \InvalidArgumentException();
            }
            return;
        }
        foreach (['student_id', 'person_id', 'pursuit_id', 'year'] as $key) {
            if ($before[$key] !== $after[$key]) {
                throw new \InvalidArgumentException();
            }
        }
        if ($before['period']['id'] !== $after['period']['id']) {
            throw new \InvalidArgumentException();
        }
        if ($after['voided']) {
            if ($before['voided']) {
                throw new \InvalidArgumentException();
            }
            foreach (array_diff(array_keys($before), ['voided', 'action_on', 'owner_message']) as $key) {
                if (LedgerSchema::hash([$before[$key]]) !== LedgerSchema::hash([$after[$key]])) {
                    throw new \InvalidArgumentException();
                }
            }
        }
    }
}
