<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Brick\Math\BigRational;
use Domain\Finance\ValueObject\LedgerSchema;

use function Codefy\Framework\Helpers\trans;

/** Actual component associations and exact fractions; display rounding belongs to the final combined basis. */
final class PellCostProration
{
    public const string TOTAL = 'total_lesser_fraction';
    public const string SEPARATE = 'separate_hours_weeks';

    public static function separate(#[\SensitiveParameter] array $input): array
    {
        $evidence = $input['separate'];
        if (!is_array($evidence)) {
            throw new \InvalidArgumentException();
        }
        LedgerSchema::keys($evidence, ['licensing_basis', 'qualified']);
        if (
            $evidence['qualified'] !== true ||
            ($input['costs']['licensing'] === 0 ? $evidence['licensing_basis'] !== null
                : !in_array($evidence['licensing_basis'], ['hours', 'weeks'], true))
        ) {
            throw new \InvalidArgumentException(trans(
                'Qualify the component associations and the actual hours or weeks basis of any licensing cost.'
            ));
        }
        $components = [
            'hours' => ['tuition', 'fees', 'books', 'loan_fees'],
            'weeks' => ['housing', 'food', 'transportation', 'personal', 'dependent_care', 'disability'],
        ];
        if ($evidence['licensing_basis'] !== null) {
            $components[$evidence['licensing_basis']][] = 'licensing';
        }
        $groups = [];
        foreach ($components as $basis => $keys) {
            $multiplier = $basis === 'hours'
            ? BigRational::ofFraction($input['year_hours_milli'], $input['period_hours_milli'])
            : BigRational::ofFraction($input['year_weeks'], $input['period_weeks']);
            $source = array_sum(array_intersect_key($input['costs'], array_flip($keys)));
            $exact = $multiplier->multipliedBy($source);
            $groups[$basis] = [
                'components' => $keys, 'source_total_minor' => $source,
                'multiplier_numerator' => (string) $multiplier->getNumerator(),
                'multiplier_denominator' => (string) $multiplier->getDenominator(),
                'annual_numerator' => (string) $exact->getNumerator(),
                'annual_denominator' => (string) $exact->getDenominator(),
            ];
        }
        return $groups;
    }
}
