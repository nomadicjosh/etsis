<?php

declare(strict_types=1);

namespace Domain\Payments\ValueObject;

use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Finance\ValueObject\Money;
use Domain\Shared\ValueObject\DerivedIdentity;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** Certification freezes accepted sources; it neither posts money nor changes them. */
final class StatementCloseRules
{
    public static function reason(#[\SensitiveParameter] string $reason): void
    {
        if (
            !mb_check_encoding($reason, 'UTF-8') || trim($reason) === '' || mb_strlen($reason) > 1000 ||
            preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $reason)
        ) {
            throw new \InvalidArgumentException(trans('Provide a concise private accounting review reason.'));
        }
    }

    public static function id(array $payout): EntityId
    {
        return DerivedIdentity::from(
            new EntityId('00000000000000000000000001'),
            'sis.statement_close:' . LedgerSchema::hash(array_intersect_key(
                $payout,
                array_flip(['provider', 'merchant', 'live', 'currency', 'payout_id'])
            ))
        );
    }

    public static function payout(array $p): void
    {
        LedgerSchema::keys($p, ['provider', 'merchant', 'live', 'currency', 'payout_id',
            'transaction_id', 'amount_minor']);
        SettlementSchema::providerId($p['merchant'], 'acct');
        SettlementSchema::providerId($p['payout_id'], 'po');
        SettlementSchema::providerId($p['transaction_id'], 'txn');
        if (
            $p['provider'] !== 'stripe' || !is_bool($p['live']) || !is_int($p['amount_minor']) ||
            $p['amount_minor'] <= 0
        ) {
            throw new \InvalidArgumentException();
        }
        new Money($p['amount_minor'], $p['currency']);
    }

    public static function reference(array $r): void
    {
        LedgerSchema::keys($r, ['id', 'version', 'event_id', 'definition_hash', 'journal_event_id', 'asset_id',
            ...(isset($r['allocation_state']) ? ['allocation_state'] : [])]);
        if (isset($r['allocation_state'])) {
            $a = $r['allocation_state'];
            LedgerSchema::keys($a, ['version', 'hash']);
            if (
                $r['journal_event_id'] === null || !is_int($a['version']) || $a['version'] < 1 || $a['version'] > 64
                || !is_string($a['hash']) || preg_match('/^[a-f0-9]{64}$/D', $a['hash']) !== 1
            ) {
                throw new \InvalidArgumentException();
            }
        }
        new EntityId($r['id']);
        new EntityId($r['asset_id']);
        new EntityId($r['event_id']);
        if ($r['journal_event_id'] !== null) {
            new EntityId($r['journal_event_id']);
        }
        if (
            !is_int($r['version']) || $r['version'] < 1 || $r['version'] > 64 ||
            !is_string($r['definition_hash']) || preg_match('/^[a-f0-9]{64}$/D', $r['definition_hash']) !== 1
        ) {
            throw new \InvalidArgumentException();
        }
    }

    public static function definition(#[\SensitiveParameter] array $d): void
    {
        LedgerSchema::keys($d, ['action', 'payout', 'snapshot']);
        self::payout($d['payout']);
        if (!in_array($d['action'], ['certify', 'reopen'], true)) {
            throw new \InvalidArgumentException();
        }
        if ($d['action'] === 'reopen') {
            if ($d['snapshot'] !== null) {
                throw new \InvalidArgumentException();
            }
            return;
        }
        $s = $d['snapshot'];
        LedgerSchema::keys($s, ['statement_id', 'statement_version', 'checked_on', 'rows', 'bank']);
        new EntityId($s['statement_id']);
        SettlementSchema::date($s['checked_on']);
        self::reference($s['bank']);
        if ($s['bank']['journal_event_id'] === null) {
            throw new \InvalidArgumentException();
        }
        if (
            !is_int($s['statement_version']) || $s['statement_version'] < 1 ||
            !array_is_list($s['rows']) || count($s['rows']) < 1 || count($s['rows']) > 5000 ||
            strlen(json_encode($s, JSON_THROW_ON_ERROR)) > 524288
        ) {
            throw new \InvalidArgumentException(trans(
                'Use a complete bounded statement for accounting certification.'
            ));
        }
        $seen = [];
        $sum = 0;
        foreach ($s['rows'] as $entry) {
            LedgerSchema::keys($entry, ['row', 'settlement']);
            $r = $entry['row'];
            LedgerSchema::keys($r, ['transaction_id', 'source_id', 'currency', 'gross_minor', 'fee_minor',
                'net_minor', 'created_on', 'available_on', 'type', 'converted']);
            SettlementSchema::providerId($r['transaction_id'], 'txn');
            if ($r['source_id'] !== null) {
                SettlementSchema::providerId($r['source_id'], 'ch');
            }
            foreach (['gross_minor', 'fee_minor', 'net_minor'] as $key) {
                if (!is_int($r[$key])) {
                    throw new \InvalidArgumentException();
                }
                new Money($r[$key], $r['currency']);
            }
            SettlementSchema::date($r['created_on']);
            SettlementSchema::date($r['available_on']);
            self::reference($entry['settlement']);
            $hasJournal = $r['type'] === 'charge' ? $r['fee_minor'] !== 0 : $r['net_minor'] !== 0;
            if (
                ($entry['settlement']['journal_event_id'] !== null) !== $hasJournal ||
                ($r['type'] === 'charge') !== ($r['source_id'] !== null)
            ) {
                throw new \InvalidArgumentException();
            }
            if (
                isset($seen[$r['transaction_id']]) || $r['converted'] !== false ||
                $entry['settlement']['asset_id'] !== $s['bank']['asset_id'] ||
                !in_array($r['type'], ['charge', 'stripe_fee', 'stripe_fx_fee', 'tax_fee'], true) ||
                $r['currency'] !== $d['payout']['currency'] ||
                $r['gross_minor'] - $r['fee_minor'] !== $r['net_minor'] ||
                $entry['settlement']['id'] !== SettlementSchema::id(array_replace($d['payout'], $r))->value
            ) {
                throw new \InvalidArgumentException(trans(
                    'Every statement entry must have one exact supported accounting source.'
                ));
            }
            $seen[$r['transaction_id']] = true;
            $sum += $r['net_minor'];
        }
        if ($sum !== $d['payout']['amount_minor'] || $s['bank']['id'] !== SettlementSchema::id($d['payout'])->value) {
            throw new \InvalidArgumentException(trans('The complete statement and bank payout amounts must agree.'));
        }
    }
}
