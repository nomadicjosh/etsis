<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Domain\Aid\Service\PellFederalReportChain;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/** A school resolution preserves the original rejection and independently accepted retry. */
final class PellFederalRetryRules
{
    public const array FLAGS = ['source_qualified', 'inventory_qualified', 'retry_qualified', 'qualified'];
    public const array INPUT = ['kind', 'accepted_id', 'reference', ...self::FLAGS];

    public static function input(#[\SensitiveParameter] array $a): void
    {
        LedgerSchema::keys($a, self::INPUT);
        if ($a['kind'] !== 'resolve_retry') {
            throw new InvalidArgumentException();
        }
        new EntityId($a['accepted_id']);
        SapRules::text($a['reference'], 200);
        foreach (self::FLAGS as $key) {
            if ($a[$key] !== true) {
                throw new InvalidArgumentException(trans('Qualify the original rejection and genuine accepted retry.'));
            }
        }
    }

    public static function action(#[\SensitiveParameter] array $a): void
    {
        LedgerSchema::keys($a, [...self::INPUT, 'basis', 'preview']);
        self::input(array_diff_key($a, ['basis' => true, 'preview' => true]));
        LedgerSchema::keys($a['basis'], [
            'parent', 'rejected', 'accepted', 'current', 'financial_hash', 'inventory_hash',
        ]);
        foreach (['parent', 'rejected', 'accepted', 'current'] as $key) {
            FederalExchangeRules::position($a['basis'][$key]);
        }
        foreach (['financial_hash', 'inventory_hash'] as $key) {
            if (!is_string($a['basis'][$key]) || preg_match('/^[a-f0-9]{64}$/D', $a['basis'][$key]) !== 1) {
                throw new InvalidArgumentException();
            }
        }
        $p = $a['preview'];
        LedgerSchema::keys($p, ['number', 'sequence', 'current_id', 'current_source', 'current_sequence',
            'accepted_amount_minor',
            'credit_ids', 'amount_minor', 'disbursed_on']);
        EligibilityRules::date($p['disbursed_on']);
        new EntityId($p['current_id']);
        if (
            !is_int($p['number']) || $p['number'] < 1 || $p['number'] > 20 ||
            !is_int($p['sequence']) || $p['sequence'] < 1 || $p['sequence'] > 65 ||
            !is_int($p['current_sequence']) || $p['current_sequence'] < $p['sequence'] || $p['current_sequence'] > 90 ||
            !is_int($p['accepted_amount_minor']) || $p['accepted_amount_minor'] < 0 ||
            $p['accepted_amount_minor'] > 99999999 ||
            !is_int($p['amount_minor']) || $p['amount_minor'] < 0 || $p['amount_minor'] > 99999999 ||
            !is_array($p['credit_ids']) || !array_is_list($p['credit_ids']) ||
            $p['credit_ids'] === [] || count($p['credit_ids']) > 63 ||
            count(array_unique($p['credit_ids'], SORT_REGULAR)) !== count($p['credit_ids']) ||
            $a['accepted_id'] !== $a['basis']['accepted']['id'] ||
            !in_array($p['current_source'], ['school', 'web'], true) ||
            ($p['current_source'] === 'school' && $p['current_sequence'] > 65) ||
            ($p['current_source'] === 'web' && $p['current_sequence'] < 66) ||
            ($p['current_source'] === 'school' && $p['current_id'] !== $a['basis']['current']['id']) ||
            $a['accepted_id'] === $a['basis']['rejected']['id']
        ) {
            throw new InvalidArgumentException();
        }
        foreach ($p['credit_ids'] as $id) {
            new EntityId($id);
        }
    }

    public static function apply(
        #[\SensitiveParameter] array $s,
        #[\SensitiveParameter] array $a,
        array $position
    ): array {
        self::action($a);
        $r = $s['request'];
        if (
            $r['facts']['purpose'] !== 'disbursement' || $s['release'] !== null ||
            !in_array($s['status'], ['review_required', 'resolved_retry'], true) ||
            count($s['retry_resolutions']) >= 8 ||
            $a['basis']['rejected']['id'] !== $r['file']['id'] ||
            $a['basis']['rejected']['source_hash'] !== LedgerSchema::hash($s) ||
            $a['basis']['rejected']['version'] !== $position['version'] - 1 ||
            $a['basis']['parent']['id'] !== $r['award']['id'] ||
            $a['preview']['number'] !== $r['facts']['number'] ||
            $a['preview']['sequence'] !== $r['preview']['disbursement']['sequence'] ||
            $a['preview']['credit_ids'] !== $r['facts']['credit_ids'] ||
            $a['preview']['disbursed_on'] !== $r['preview']['disbursement']['disbursed_on'] ||
            PellFederalReportChain::outcome(['state' => $s]) !== 'R'
        ) {
            throw new InvalidArgumentException(trans('Resolve only a genuine rejected school report through its ' .
                'accepted retry.'));
        }
        $s['retry_resolutions'][] = $a + $position;
        $s['status'] = 'resolved_retry';
        return $s;
    }
}
