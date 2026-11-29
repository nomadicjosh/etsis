<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

final class SapAppealPresentation
{
    public static function summary(array $s, bool $private): array
    {
        $result = [];
        $settings = $s['decision']['assessment']['definition']['policy']['definition']['outcomes']['appeals'] ?? null;
        $result['appeal_options'] = $settings;
        if (isset($s['appeal'])) {
            $a = $s['appeal'];
            $result['appeal'] = [
                'id' => $a['id'],
                'status' => $a['status'],
                'purpose' => $a['request']['purpose'],
                'submitted_on' => $a['request']['occurred_on'],
            ];
            if ($private) {
                $result['appeal'] += array_intersect_key($a['request'], array_flip(['why_failed', 'what_changed']));
            }
            if (isset($a['offer'])) {
                $result['appeal']['offer'] = ['plan' => $a['offer']['plan'], 'message' => $a['offer']['message']];
            }
        }
        if (isset($s['plan'])) {
            $result['plan'] = array_intersect_key(
                $s['plan'],
                array_flip(['id', 'accepted_version', 'status', 'terms', 'finish_on', 'finish_kind'])
            );
            $result['appeal_options'] = $s['plan']['appeal_policy'];
        }
        return $result;
    }

    public static function action(array $d): array
    {
        $item = array_intersect_key(
            $d,
            array_flip([
                'kind', 'occurred_on', 'purpose', 'message', 'approved', 'recovery',
                'accept', 'complete', 'why_failed', 'what_changed',
            ])
        );
        if ($d['kind'] === 'appeal_decided' && $d['plan'] !== null) {
            $item['plan'] = $d['plan'];
        }
        if ($d['kind'] === 'plan_reviewed') {
            $item['period'] = $d['decision']['period'];
        }
        return $item;
    }

    public static function staff(array $r, bool $private): array
    {
        if ($private) {
            return $r;
        }
        if (isset($r['state']['appeal'])) {
            unset(
                $r['state']['appeal']['request']['why_failed'],
                $r['state']['appeal']['request']['what_changed'],
                $r['state']['appeal']['review']['reference'],
                $r['state']['appeal']['offer']['reference']
            );
        }
        foreach ($r['history'] as &$h) {
            if (!in_array($h['definition']['kind'], SapAppealRules::TYPES, true)) {
                continue;
            }
            unset(
                $h['reason'],
                $h['input_hash'],
                $h['basis_hash'],
                $h['operation_id'],
                $h['actor_id'],
                $h['definition']['why_failed'],
                $h['definition']['what_changed'],
                $h['definition']['reference']
            );
        }
        unset($h);
        return $r;
    }
}
