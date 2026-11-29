<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\ValueObject\LoadDeterminationSnapshot;

use function Codefy\Framework\Helpers\trans;

/** Explicit institution-defined categories; no inferred census, elapsed academic years or federal eligibility. */
final class SapApplicabilityRules
{
    public static function categories(array $categories): void
    {
        LedgerSchema::keys($categories, ['cohort', 'load_code']);
        if ($categories['cohort'] === null && $categories['load_code'] === null) {
            throw new \InvalidArgumentException(trans('Choose a catalog cohort or enter a load-classification code.'));
        }
        if ($categories['cohort'] !== null) {
            LedgerSchema::keys($categories['cohort'], ['id', 'code']);
            new EntityId($categories['cohort']['id']);
            SapRules::text($categories['cohort']['code'], 80);
        }
        if ($categories['load_code'] !== null) {
            self::loadCode($categories['load_code']);
        }
    }

    public static function loadCode(mixed $code): void
    {
        if (!is_string($code) || preg_match('/^[A-Z0-9][A-Z0-9_.\/-]{0,31}$/D', $code) !== 1) {
            throw new \InvalidArgumentException(trans(
                'Use the exact uppercase enrollment-load classification code, up to 32 characters.'
            ));
        }
    }

    public static function intersect(array $a, array $b): bool
    {
        $ac = $a['categories'] ?? null;
        $bc = $b['categories'] ?? null;
        foreach (['cohort', 'load_code'] as $key) {
            $left = $key === 'cohort' ? ($ac[$key]['id'] ?? null) : ($ac[$key] ?? null);
            $right = $key === 'cohort' ? ($bc[$key]['id'] ?? null) : ($bc[$key] ?? null);
            if ($left !== null && $right !== null && $left !== $right) {
                return false;
            }
        }
        return true;
    }

    public static function context(?array $snapshot): array
    {
        return ['cohort_year_id' => $snapshot['cohort']['catalog']['year_id'] ?? null,
            'load_code' => isset($snapshot['load']) ?
                (new LoadDeterminationSnapshot($snapshot['load']['definition']))->classification['code'] ?? null
                : null];
    }

    public static function snapshot(array $snapshot, array $assessment, string $checkedOn): void
    {
        LedgerSchema::keys($snapshot, ['cohort', 'load']);
        if ($snapshot['cohort'] === null && $snapshot['load'] === null) {
            throw new \InvalidArgumentException();
        }
        if ($snapshot['cohort'] !== null) {
            $c = $snapshot['cohort'];
            LedgerSchema::keys($c, ['position', 'catalog']);
            LedgerSchema::keys($c['catalog'], ['catalog_id', 'year_id', 'year_code', 'revision']);
            new EntityId($c['catalog']['catalog_id']);
            new EntityId($c['catalog']['year_id']);
            SapRules::text($c['catalog']['year_code'], 80);
            if (
                !is_int($c['position']) || $c['position'] < 1 || !is_int($c['catalog']['revision']) ||
                $c['catalog']['revision'] < 1
            ) {
                throw new \InvalidArgumentException();
            }
        }
        if ($snapshot['load'] !== null) {
            $load = $snapshot['load'];
            LedgerSchema::keys($load, ['id', 'event_id', 'definition']);
            new EntityId($load['id']);
            new EntityId($load['event_id']);
            $s = new LoadDeterminationSnapshot($load['definition']);
            $d = $s->data;
            if (
                $d['student_id'] !== $assessment['student_id'] || $d['pursuit_id'] !== $assessment['pursuit_id'] ||
                $d['program']['id'] !== $assessment['program']['id'] ||
                $d['term']['id'] !== $assessment['term']['id'] ||
                $d['term']['starts_on'] !== $assessment['term']['starts_on'] ||
                $d['term']['ends_on'] !== $assessment['term']['ends_on'] || $d['as_of_date'] > $checkedOn ||
                $s->classification === null
            ) {
                throw new \InvalidArgumentException();
            }
        }
    }

    public static function visible(array $snapshot): array
    {
        $load = $snapshot['load'] === null ? null : new LoadDeterminationSnapshot($snapshot['load']['definition']);
        return ['cohort_code' => $snapshot['cohort']['catalog']['year_code'] ?? null,
            'load' => $load === null ? null : ['code' => $load->classification['code'],
                'label' => $load->classification['label'], 'as_of_date' => $load->data['as_of_date'],
                'credits_milli' => $load->creditsMilli]];
    }
}
