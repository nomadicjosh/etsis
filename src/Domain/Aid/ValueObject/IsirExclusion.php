<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** Source-bound exclusion decisions; evidence and sensitive circumstances stay in approved custody. */
final class IsirExclusion
{
    public const array ACTIONS = ['verification_excluded', 'exclusion_voided'];

    public static function catalog(): array
    {
        return [
            'student_death' => ['scope' => 'all', 'facts' => ['student_died', 'disbursement_limits_reviewed']],
            'not_recipient' => ['scope' => 'all', 'facts' => ['no_aid_other_than_verification']],
            'unsubsidized_only' => ['scope' => 'financial', 'facts' => ['only_unsubsidized_eligible']],
            'verified_elsewhere' => ['scope' => 'all', 'facts' => [
                'transferred_after_verification', 'same_award_year', 'same_fafsa_information', 'school_letter_held',
            ]],
            'post_enrollment' => ['scope' => 'all', 'facts' => [
                'selected_after_enrollment', 'no_reenrollment', 'no_further_disbursements',
            ]],
            'parents_deceased' => ['scope' => 'parents', 'facts' => [
                'dependent_student', 'no_reason_inaccurate', 'parents_or_custodial_parent_died',
            ]],
            'parents_incapacitated' => ['scope' => 'parents', 'facts' => [
                'dependent_student', 'no_reason_inaccurate', 'applicable_parents_incapacitated',
            ]],
            'parents_abroad' => ['scope' => 'parents', 'facts' => [
                'dependent_student', 'no_reason_inaccurate', 'parents_abroad_uncontactable',
            ]],
            'parents_unlocatable' => ['scope' => 'parents', 'facts' => [
                'dependent_student', 'no_reason_inaccurate', 'parents_contact_unobtainable',
            ]],
            'spouse_deceased' => ['scope' => 'spouse', 'facts' => [
                'independent_student', 'no_reason_inaccurate', 'spouse_died',
            ]],
            'spouse_incapacitated' => ['scope' => 'spouse', 'facts' => [
                'independent_student', 'no_reason_inaccurate', 'spouse_incapacitated',
            ]],
            'spouse_abroad' => ['scope' => 'spouse', 'facts' => [
                'independent_student', 'no_reason_inaccurate', 'spouse_abroad_uncontactable',
            ]],
            'spouse_unlocatable' => ['scope' => 'spouse', 'facts' => [
                'independent_student', 'no_reason_inaccurate', 'spouse_contact_unobtainable',
            ]],
            'disaster' => ['scope' => 'all', 'facts' => [
                'individual_assistance_disaster', 'affected_at_disaster', 'records_lost_destroyed',
                'reconstruction_attempted', 'applicable_relief_reviewed',
            ]],
        ];
    }

    public static function rules(int $year): array
    {
        IsirVerification::rules($year);
        return ['award_year' => $year,
            'source' => 'FSA-AVG4-668.54-GEN17-08-' . $year . '-reviewed-2026-11-28'];
    }

    public static function schema(string $action, array $d): void
    {
        $fields = ['exclusion_id', 'person_id', 'transaction_uuid', 'group', 'year', 'acted_on',
            'reference', 'input_hash', 'person_basis'];
        LedgerSchema::keys($d, $action === 'verification_excluded'
            ? [...$fields, 'ground', 'scope', 'facts', 'external_transaction', 'rules'] : $fields);
        new EntityId($d['exclusion_id']);
        new EntityId($d['person_id']);
        new AwardYear($d['year']);
        if (
            !in_array($d['group'], ['V1', 'V4', 'V5'], true) ||
            !is_string($d['transaction_uuid']) ||
            preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $d['transaction_uuid']) !== 1
        ) {
            throw new \InvalidArgumentException();
        }
        foreach (['input_hash', 'person_basis'] as $key) {
            if (!is_string($d[$key]) || preg_match('/^[a-f0-9]{64}$/D', $d[$key]) !== 1) {
                throw new \InvalidArgumentException();
            }
        }
        IsirVerification::date($d['acted_on']);
        IsirSchema::text($d['reference'], 100);
        if ($action === 'exclusion_voided') {
            return;
        }
        $rule = self::catalog()[$d['ground']] ?? throw new \InvalidArgumentException();
        $expected = $rule['facts'];
        $facts = $d['facts'];
        if (!is_array($facts) || !array_is_list($facts) || count($facts) > 6) {
            throw new \InvalidArgumentException();
        }
        sort($facts);
        sort($expected);
        if ($d['scope'] !== $rule['scope'] || $facts !== $expected) {
            throw new \InvalidArgumentException(trans('Verify every condition for the selected exclusion.'));
        }
        if ($d['ground'] === 'verified_elsewhere') {
            if (
                !is_int($d['external_transaction']) || $d['external_transaction'] < 1 ||
                $d['external_transaction'] > 99
            ) {
                throw new \InvalidArgumentException(
                    trans('Record the valid ISIR transaction number in the school letter.'),
                );
            }
        } elseif ($d['external_transaction'] !== null) {
            throw new \InvalidArgumentException();
        }
        LedgerSchema::keys($d['rules'], ['award_year', 'source']);
        if ($d['rules']['award_year'] !== $d['year']) {
            throw new \InvalidArgumentException();
        }
        IsirSchema::text($d['rules']['source'], 100);
    }

    public static function current(array $state): ?array
    {
        $e = $state['exclusions'] ?? [];
        return $e['items'][$e['current'] ?? ''] ?? null;
    }

    public static function invalidate(array $state): array
    {
        if (isset($state['exclusions'])) {
            $state['exclusions']['current'] = null;
        }
        return $state;
    }

    public static function apply(array $state, string $action, array $d): array
    {
        self::schema($action, $d);
        $e = $state['exclusions'] ?? ['items' => [], 'current' => null];
        if ($action === 'verification_excluded') {
            $scope = IsirVerification::scope($state) + ['year' => $state['transactions'][$state['latest']]['year']];
            foreach ($scope as $key => $value) {
                if ($d[$key] !== $value) {
                    throw new \InvalidArgumentException();
                }
            }
            if ($d['acted_on'] < $state['transactions'][$state['latest']]['processed_on']) {
                throw new \InvalidArgumentException(
                    trans('Review the exclusion on or after the source processing date.'),
                );
            }
            if ($e['current'] !== null || isset($e['items'][$d['exclusion_id']])) {
                throw new \InvalidArgumentException(
                    trans('Void the current exclusion before recording its replacement.'),
                );
            }
            $e['items'][$d['exclusion_id']] = $d + ['voided' => false];
            $e['current'] = $d['exclusion_id'];
        } else {
            $old = $e['items'][$d['exclusion_id']] ?? throw new \InvalidArgumentException();
            foreach (['person_id', 'transaction_uuid', 'group', 'year'] as $key) {
                if ($old[$key] !== $d[$key]) {
                    throw new \InvalidArgumentException();
                }
            }
            if ($old['voided'] || $d['acted_on'] < $old['acted_on']) {
                throw new \InvalidArgumentException(trans('Record a valid correction date for an active exclusion.'));
            }
            $e['items'][$d['exclusion_id']]['voided'] = true;
            $e['items'][$d['exclusion_id']]['voided_on'] = $d['acted_on'];
            $e['items'][$d['exclusion_id']]['void_reference'] = $d['reference'];
            if ($e['current'] === $d['exclusion_id']) {
                $e['current'] = null;
            }
        }
        $state['exclusions'] = $e;
        if (isset($state['verification'])) {
            $state['verification']['current_result'] = null;
        }
        if (isset($state['resolution'])) {
            $state['resolution']['current_clearance'] = null;
        }
        $state['disposition'] = 'pending';
        return $state;
    }
}
