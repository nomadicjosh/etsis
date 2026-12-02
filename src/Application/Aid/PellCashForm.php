<?php

declare(strict_types=1);

namespace Application\Aid;

use Application\Http\FormInput;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Finance\ValueObject\Money;

/** Shared browser contract; amounts and known classifications still come from the protected account. */
final class PellCashForm
{
    public static function recovery(#[\SensitiveParameter] array $raw, string $kind): array
    {
        $flags = \Domain\Aid\ValueObject\PellCashRestorationRules::qualifications($kind);
        foreach (['qualifications', 'cash', 'allocations', 'reinstated'] as $key) {
            if (!is_array($raw[$key] ?? null)) {
                throw new \InvalidArgumentException();
            }
        }
        if ($kind === 'void_check' && !array_key_exists('policy_due_on', $raw)) {
            throw new \InvalidArgumentException();
        }
        $f = new FormInput($raw);
        return ['amount_minor' => $f->integer('amount_minor', 1, Money::MAX_MINOR), 'on' => $f->text('on', 10),
            'reference' => $f->text('reference', 200), 'asset_id' => $f->id('asset_id')->value,
            'requirements_reference' => $f->text('requirements_reference', 200),
            'qualifications' => self::flags($raw['qualifications'], $flags), 'cash' => self::cash($raw['cash']),
            'allocations' => self::allocations($raw['allocations']),
            'reinstated' => self::allocations($raw['reinstated']),
            ...($kind === 'void_check' ? ['unclaimed_on' => $f->text('unclaimed_on', 10),
                'void_method' => $f->text('void_method', 30),
                'policy_due_on' => $raw['policy_due_on'] === null ? null : $f->text('policy_due_on', 10)] : [])];
    }

    public static function allocations(#[\SensitiveParameter] array $rows): array
    {
        if (!array_is_list($rows) || count($rows) > 1000) {
            throw new \InvalidArgumentException();
        }
        $result = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new \InvalidArgumentException();
            }
            LedgerSchema::keys($row, ['id', 'amount_minor']);
            $f = new FormInput($row);
            $result[] = ['id' => $f->id('id')->value, 'amount_minor' => $f->integer(
                'amount_minor',
                1,
                Money::MAX_MINOR
            )];
        }
        return $result;
    }

    public static function flags(#[\SensitiveParameter] array $raw, array $keys): array
    {
        LedgerSchema::keys($raw, $keys);
        $form = new FormInput($raw);
        return array_combine($keys, array_map($form->requiredBoolean(...), $keys));
    }

    public static function cash(#[\SensitiveParameter] array $raw): array
    {
        LedgerSchema::keys($raw, ['credits', 'charges', 'cash_payments', 'lots', 'reference', 'qualifications']);
        foreach (['credits', 'charges', 'cash_payments', 'lots'] as $group) {
            if (!is_array($raw[$group]) || !array_is_list($raw[$group]) || count($raw[$group]) > 1000) {
                throw new \InvalidArgumentException();
            }
            $rows = [];
            foreach ($raw[$group] as $row) {
                if (!is_array($row)) {
                    throw new \InvalidArgumentException();
                }
                LedgerSchema::keys($row, match ($group) {
                    'charges' => ['id', 'allowable_minor'],
                    'lots' => ['id', 'created_on', 'outstanding_minor'],
                    default => ['id', 'title_iv'],
                });
                $item = new FormInput($row);
                $rows[] = ['id' => $item->id('id')->value] + match ($group) {
                    'charges' => ['allowable_minor' => $item->integer('allowable_minor', 0, Money::MAX_MINOR)],
                    'lots' => ['created_on' => $item->text('created_on', 10),
                        'outstanding_minor' => $item->integer('outstanding_minor', 1, Money::MAX_MINOR)],
                    default => ['title_iv' => $item->requiredBoolean('title_iv')],
                };
            }
            $raw[$group] = $rows;
        }
        $raw['reference'] = new FormInput($raw)->text('reference', 200);
        if (!is_array($raw['qualifications'])) {
            throw new \InvalidArgumentException();
        }
        $raw['qualifications'] = self::flags($raw['qualifications'], [
            'inventory_qualified', 'classification_qualified', 'allowability_qualified', 'cash_qualified',
            'original_creation_qualified', 'ordinary_deadline_qualified',
        ]);
        return $raw;
    }
}
