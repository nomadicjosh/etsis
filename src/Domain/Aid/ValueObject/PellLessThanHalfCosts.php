<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** Qualified ordinary standard-term COA; an inclusion decision never establishes a payment or enrollment fact. */
final class PellLessThanHalfCosts
{
    public const string SCOPE = 'ordinary_less_than_half_time';

    public static function validateInventory(#[\SensitiveParameter] array $inventory): void
    {
        if (!array_is_list($inventory) || count($inventory) > 40) {
            throw new \InvalidArgumentException();
        }
        $previous = '';
        foreach ($inventory as $row) {
            LedgerSchema::keys($row, ['id', 'version', 'event_id', 'source_hash', 'period_id',
                'starts_on', 'ends_on', 'claimed_thirds', 'observation_hash']);
            foreach (['id', 'event_id', 'period_id'] as $key) {
                new EntityId($row[$key]);
            }
            EligibilityRules::date($row['starts_on']);
            EligibilityRules::date($row['ends_on']);
            if (
                strcmp($previous, $row['id']) >= 0 || $row['starts_on'] > $row['ends_on'] ||
                !is_int($row['version']) || $row['version'] < 1 || $row['version'] > 64 ||
                !is_string($row['source_hash']) || preg_match('/^[a-f0-9]{64}$/D', $row['source_hash']) !== 1 ||
                !in_array($row['claimed_thirds'], [0, 2, 3], true) ||
                ($row['claimed_thirds'] === 0 ? $row['observation_hash'] !== null
                    : (!is_string($row['observation_hash']) ||
                        preg_match('/^[a-f0-9]{64}$/D', $row['observation_hash']) !== 1))
            ) {
                throw new \InvalidArgumentException();
            }
            $previous = $row['id'];
        }
    }

    public static function calculate(#[\SensitiveParameter] array $input): array
    {
        $evidence = $input['less_half'];
        if (!is_array($evidence)) {
            throw new \InvalidArgumentException();
        }
        LedgerSchema::keys($evidence, ['include_living', 'history']);
        if (!is_bool($evidence['include_living']) || $input['costs']['personal'] !== 0) {
            throw new \InvalidArgumentException(trans(
                'Exclude miscellaneous personal expenses from less-than-half-time Pell costs.'
            ));
        }
        if (!$evidence['include_living']) {
            if ($evidence['history'] !== null || $input['costs']['housing'] !== 0 || $input['costs']['food'] !== 0) {
                throw new \InvalidArgumentException(trans('Exclude housing and food when no allowance is claimed.'));
            }
            return ['included' => false, 'term_thirds' => 0, 'total_after_thirds' => null,
                'consecutive_after_thirds' => null, 'known_prior_thirds' => 0, 'future_reserved_thirds' => 0];
        }
        $history = $evidence['history'];
        if (!is_array($history)) {
            throw new \InvalidArgumentException();
        }
        LedgerSchema::keys($history, ['observed_on', 'prior_total_thirds', 'prior_consecutive_thirds',
            'reference', 'qualified', 'institution', 'period']);
        AttendanceCosts::text($history['reference'], 200);
        EligibilityRules::date($history['observed_on']);
        LedgerSchema::keys($history['period'], ['id', 'code', 'starts_on', 'ends_on']);
        AttendanceCosts::term($history['period']);
        self::validateInventory($history['institution']);
        foreach (['prior_total_thirds', 'prior_consecutive_thirds'] as $key) {
            if (!is_int($history[$key]) || !in_array($history[$key], [0, 2, 3, 4, 5, 6, 7, 8, 9], true)) {
                throw new \InvalidArgumentException();
            }
        }
        $prior = $future = 0;
        foreach ($history['institution'] as $row) {
            if ($row['claimed_thirds'] === 0) {
                continue;
            }
            if ($row['period_id'] === $history['period']['id']) {
                throw new \InvalidArgumentException(trans('This covered term already has an allowance inclusion.'));
            }
            if ($row['ends_on'] < $history['period']['starts_on']) {
                $prior += $row['claimed_thirds'];
            } elseif ($row['starts_on'] > $history['period']['ends_on']) {
                $future += $row['claimed_thirds'];
            } else {
                throw new \InvalidArgumentException(trans(
                    'Resolve the existing overlapping housing and food inclusion decision first.'
                ));
            }
        }
        $units = $input['calendar'] === 'semester' ? 3 : 2;
        $total = $history['prior_total_thirds'] + $units;
        $consecutive = $history['prior_consecutive_thirds'] + $units;
        if (
            $history['qualified'] !== true || $input['costs']['food'] < 1 ||
            $history['prior_consecutive_thirds'] > $history['prior_total_thirds'] ||
            $history['prior_total_thirds'] < $prior || $total + $future > 9 || $consecutive > 6
        ) {
            throw new \InvalidArgumentException(trans(
                'Qualify complete prior allowance history, the three-semester total and two-semester consecutive limit.'
            ));
        }
        return ['included' => true, 'term_thirds' => $units, 'total_after_thirds' => $total,
            'consecutive_after_thirds' => $consecutive, 'known_prior_thirds' => $prior,
            'future_reserved_thirds' => $future];
    }
}
