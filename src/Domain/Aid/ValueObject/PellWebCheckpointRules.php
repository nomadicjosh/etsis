<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/** Observing an independent COD web response never creates a school submission or a money movement. */
final class PellWebCheckpointRules
{
    public static function result(#[\SensitiveParameter] array $r): void
    {
        LedgerSchema::keys($r, ['origin_id', 'document_id', 'document_type', 'document_status', 'document_edits',
            'process_on', 'status', 'records', 'checkpoint', 'correction']);
        new EntityId($r['origin_id']);
        if (
            !is_string($r['document_id']) ||
            preg_match(
                '/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}\.[0-9]{10}$/D',
                $r['document_id']
            ) !== 1 ||
            $r['document_type'] !== 'WB' || !in_array($r['document_status'], ['A', 'R', 'D', null], true) ||
            !is_array($r['document_edits']) || !array_is_list($r['document_edits']) ||
            count($r['document_edits']) > 100 || count(array_unique($r['document_edits'], SORT_REGULAR)) !==
                count($r['document_edits'])
        ) {
            throw new InvalidArgumentException();
        }
        foreach ($r['document_edits'] as $code) {
            if (!is_string($code) || mb_strlen($code, 'UTF-8') > 3) {
                throw new InvalidArgumentException();
            }
        }
        if ($r['process_on'] !== null) {
            EligibilityRules::date($r['process_on']);
        }
        if (!is_array($r['records']) || !array_is_list($r['records']) || count($r['records']) !== 5) {
            throw new InvalidArgumentException();
        }
        $kinds = ['reporting_school', 'attended_school', 'student', 'pell_award', 'pell_disbursement'];
        foreach ($r['records'] as $index => $row) {
            LedgerSchema::keys($row, ['kind', 'code']);
            if ($row['kind'] !== $kinds[$index] || !in_array($row['code'], ['A', 'R', 'C', 'D', null], true)) {
                throw new InvalidArgumentException();
            }
        }
        if ($r['correction'] !== null) {
            PellCorrectedValueRules::descriptor($r['correction']);
        }
        $accepted = $r['document_status'] === 'A' && !in_array('003', $r['document_edits'], true) &&
        $r['correction'] === null &&
        array_column($r['records'], 'code') === array_fill(0, 5, 'A');
        if ($r['status'] !== ($accepted ? 'accepted' : 'review_required')) {
            throw new InvalidArgumentException();
        }
        $c = $r['checkpoint'];
        LedgerSchema::keys($c, ['number', 'sequence', 'previous_sequence', 'amount_minor', 'disbursed_on', 'actual',
            'period_starts_on', 'period_ends_on']);
        if (
            !is_int($c['number']) || $c['number'] < 1 || $c['number'] > 99 ||
            ($c['amount_minor'] !== null && (!is_int($c['amount_minor']) || $c['amount_minor'] < 0 ||
                $c['amount_minor'] > 99999999999)) || ($c['actual'] !== null && !is_bool($c['actual']))
        ) {
            throw new InvalidArgumentException();
        }
        foreach (['sequence', 'previous_sequence'] as $key) {
            if ($c[$key] !== null && (!is_int($c[$key]) || $c[$key] < 1 || $c[$key] > 99)) {
                throw new InvalidArgumentException();
            }
        }
        foreach (['disbursed_on', 'period_starts_on', 'period_ends_on'] as $key) {
            if ($c[$key] !== null) {
                EligibilityRules::date($c[$key]);
            }
        }
    }

    public static function action(#[\SensitiveParameter] array $a): void
    {
        LedgerSchema::keys($a, ['kind', 'file', 'received_on', 'reference', 'source_qualified', 'qualified', 'result']);
        FederalExchangeRules::file($a['file']);
        EligibilityRules::date($a['received_on']);
        SapRules::text($a['reference'], 200);
        self::result($a['result']);
        if (
            $a['kind'] !== 'web_response' || $a['source_qualified'] !== true || $a['qualified'] !== true ||
            $a['file']['direction'] !== 'inbound' || $a['file']['message_class'] !== 'CRPG27OP' ||
            $a['file']['external_id'] !== $a['result']['document_id']
        ) {
            throw new InvalidArgumentException(trans('Qualify the actual independently obtained COD web response.'));
        }
    }

    public static function observe(
        #[\SensitiveParameter] array $s,
        #[\SensitiveParameter] array $a,
        array $position
    ): array {
        self::action($a);
        $r = $s['request'];
        if (
            $r['facts']['purpose'] !== 'origination' || $a['result']['origin_id'] !== $r['file']['id'] ||
            $a['file']['external_id'] === $r['file']['external_id'] ||
            $a['file']['mailbox'] !== $r['file']['mailbox'] ||
            $a['received_on'] > $position['on'] ||
            ($a['result']['process_on'] !== null && $a['result']['process_on'] >
                (new \DateTimeImmutable($a['received_on']))->modify('+1 day')->format('Y-m-d'))
        ) {
            throw new InvalidArgumentException();
        }
        foreach ($s['web_responses'] as $prior) {
            if ($prior['file']['sha256'] === $a['file']['sha256']) {
                throw new InvalidArgumentException(trans('This exact COD web response is already retained.'));
            }
        }
        $s['web_responses'][] = $a + $position;
        $s['status'] = 'web_review_required';
        return $s;
    }
}
