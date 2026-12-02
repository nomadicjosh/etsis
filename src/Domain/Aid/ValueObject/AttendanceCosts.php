<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use DateTimeImmutable;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Finance\ValueObject\Money;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

final class AttendanceCosts
{
    public const array COMPONENTS = [
        'tuition', 'fees', 'books', 'housing', 'food', 'transportation', 'personal',
        'dependent_care', 'disability', 'loan_fees', 'licensing',
    ];

    public static function text(#[\SensitiveParameter] mixed $value, int $maximum, bool $multiline = false): void
    {
        $controls = $multiline ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/' : '/[\x00-\x1F\x7F]/';
        if (
            !is_string($value) || trim($value) === '' || mb_strlen($value) > $maximum ||
            !mb_check_encoding($value, 'UTF-8') || preg_match($controls, $value)
        ) {
            throw new \InvalidArgumentException(trans('Enter valid attendance budget text within the field limit.'));
        }
    }

    private static function date(mixed $value): void
    {
        $date = is_string($value) ? DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
        if ($date === false || $date->format('Y-m-d') !== $value || $value < '1900-01-01') {
            throw new \InvalidArgumentException(trans('Enter a valid attendance budget date.'));
        }
    }

    public static function total(#[\SensitiveParameter] array $costs): int
    {
        LedgerSchema::keys($costs, self::COMPONENTS);
        foreach ($costs as $value) {
            if (!is_int($value) || $value < 0 || $value > 99999999) {
                throw new \InvalidArgumentException(
                    trans('Enter non-negative attendance costs within the allowed limit.'),
                );
            }
        }
        $total = array_sum($costs);
        if ($total < 1 || $total > 999999999) {
            throw new \InvalidArgumentException(trans('The attendance budget must have a positive, bounded total.'));
        }
        return $total;
    }

    public static function term(array $term): void
    {
        LedgerSchema::keys($term, ['id', 'code', 'starts_on', 'ends_on']);
        new EntityId($term['id']);
        self::text($term['code'], 32);
        self::date($term['starts_on']);
        self::date($term['ends_on']);
        if ($term['ends_on'] < $term['starts_on']) {
            throw new \InvalidArgumentException();
        }
    }

    public static function validate(array $d): void
    {
        $extra = match ($d['kind'] ?? '') {
            'preset' => [],
            'student' => ['account_id', 'student_id', 'person_id', 'preset', 'adjustment_reference'],
            default => throw new \InvalidArgumentException(),
        };
        LedgerSchema::keys($d, ['kind', 'name', 'year', 'term', 'currency', 'costs', 'active', ...$extra,
            ...(array_key_exists('need_review', $d) ? ['need_review'] : [])]);
        self::text($d['name'], 120);
        new AwardYear($d['year']);
        self::term($d['term']);
        if (
            $d['term']['ends_on'] < $d['year'] . '-07-01' ||
            $d['term']['starts_on'] > ($d['year'] + 1) . '-06-30'
        ) {
            throw new \InvalidArgumentException(trans('The term must overlap the selected July-to-June award year.'));
        }
        if (new Money(self::total($d['costs']), $d['currency'])->decimal() === null) {
            throw new \InvalidArgumentException(trans('Choose an ISO currency with known decimal precision.'));
        }
        if (!is_bool($d['active'])) {
            throw new \InvalidArgumentException();
        }
        if ($d['kind'] === 'student') {
            foreach (['account_id', 'student_id', 'person_id'] as $key) {
                new EntityId($d[$key]);
            }
            $p = $d['preset'];
            LedgerSchema::keys($p, ['id', 'version', 'event_id', 'definition']);
            new EntityId($p['id']);
            new EntityId($p['event_id']);
            if (
                $p['definition']['kind'] !== 'preset' || !is_int($p['version']) ||
                $p['version'] < 1 || $p['version'] > 64
            ) {
                throw new \InvalidArgumentException();
            }
            self::validate($p['definition']);
            foreach (['name', 'year', 'term', 'currency'] as $key) {
                if (LedgerSchema::hash([$d[$key]]) !== LedgerSchema::hash([$p['definition'][$key]])) {
                    throw new \InvalidArgumentException();
                }
            }
            if ($d['adjustment_reference'] !== null) {
                self::text($d['adjustment_reference'], 100);
            }
            if (
                LedgerSchema::hash($d['costs']) !== LedgerSchema::hash($p['definition']['costs']) &&
                $d['adjustment_reference'] === null
            ) {
                throw new \InvalidArgumentException(
                    trans('An individual budget adjustment requires its approved evidence reference.'),
                );
            }
        }
        if (array_key_exists('need_review', $d)) {
            TermNeed::validate($d['need_review'], $d);
        }
    }

    public static function transition(?array $old, array $next): void
    {
        if ($old === null) {
            return;
        }
        $fixed = ['kind', 'year', 'currency'];
        if ($next['kind'] === 'student') {
            $fixed = [...$fixed, 'account_id', 'student_id', 'person_id'];
        }
        foreach ($fixed as $key) {
            if ($old[$key] !== $next[$key]) {
                throw new \InvalidArgumentException(
                    trans('Create a separate budget when its identity or award-year scope changes.'),
                );
            }
        }
        if ($old['term']['id'] !== $next['term']['id']) {
            throw new \InvalidArgumentException();
        }
    }
}
