<?php

declare(strict_types=1);

namespace Domain\Finance\ValueObject;

use Brick\Math\BigInteger;
use Domain\Finance\Enum\EntryType;
use Domain\Finance\LedgerLine;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;

final class OpeningPosition
{
    public static function decimal(mixed $value): void
    {
        if (!is_string($value) || !preg_match('/^(0|[1-9][0-9]{0,29})$/D', $value)) {
            throw new InvalidArgumentException('Enter a nonnegative whole minor-unit amount.');
        }
    }

    public static function conversion(array $data): void
    {
        LedgerSchema::keys($data, ['status', 'counterpart', 'posted_on', 'reference', 'period_id',
            'expected_accounts', 'expected_debits', 'expected_credits', 'cursor', 'accounts', 'journals',
                'debits', 'credits', 'digest']);
        if (!in_array($data['status'], ['pending', 'active'], true)) {
            throw new InvalidArgumentException('Invalid opening-position status.');
        }
        LedgerSchema::account($data['counterpart']);
        new EntityId($data['period_id']);
        if ($data['cursor'] !== null) {
            new EntityId($data['cursor']);
        }
        foreach (['accounts', 'expected_accounts', 'journals'] as $key) {
            if (!is_int($data[$key]) || $data[$key] < 0 || $data[$key] > 2000000000) {
                throw new InvalidArgumentException('Invalid opening-position account count.');
            }
        }
        foreach (['expected_debits', 'expected_credits', 'debits', 'credits'] as $key) {
            self::decimal($data[$key]);
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $data['posted_on']);
        if (
            !$date || $date->format('Y-m-d') !== $data['posted_on'] || !is_string($data['reference'])
            || !preg_match('/^[A-Z0-9][A-Z0-9._\/-]{0,79}$/D', $data['reference'])
            || !is_string($data['digest']) || !preg_match('/^[a-f0-9]{64}$/D', $data['digest'])
            || $data['accounts'] > $data['expected_accounts'] || $data['journals'] > $data['accounts']
        ) {
            throw new InvalidArgumentException('Invalid opening-position review.');
        }
        if (
            $data['status'] === 'active' && ($data['accounts'] !== $data['expected_accounts']
            || $data['debits'] !== $data['expected_debits'] || $data['credits'] !== $data['expected_credits'])
        ) {
            throw new InvalidArgumentException('Opening positions must reconcile before activation.');
        }
    }

    public static function validate(array $data): void
    {
        LedgerSchema::keys($data, ['book_id', 'account_id', 'student_id', 'term_id', 'currency',
            'account_position', 'balance_minor', 'entries', 'receivable', 'counterpart',
            'posted_on', 'reference', 'journal_id', 'charge', 'payment', 'refund', 'source_event_id']);
        foreach (['book_id', 'account_id', 'student_id', 'term_id', 'source_event_id'] as $key) {
            new EntityId($data[$key]);
        }
        new Money($data['balance_minor'], $data['currency']);
        foreach (['receivable', 'counterpart', 'charge', 'payment', 'refund'] as $key) {
            LedgerSchema::account($data[$key]);
        }
        if (
            $data['receivable']['id'] === $data['counterpart']['id']
            || !is_int($data['account_position']) || $data['account_position'] < 1
            || !is_array($data['entries']) || count($data['entries']) > 2000
        ) {
            throw new InvalidArgumentException('Invalid opening-position sources.');
        }
        $total = BigInteger::zero();
        foreach ($data['entries'] as $operation => $entry) {
            new EntityId($operation);
            LedgerSchema::keys($entry, ['type', 'minor', 'counterpart_id']);
            $type = EntryType::from($entry['type']);
            new Money($entry['minor'], $data['currency']);
            new EntityId($entry['counterpart_id']);
            if (
                !is_int($entry['minor']) || $entry['minor'] < 1
                || $entry['counterpart_id'] === $data['receivable']['id']
            ) {
                throw new InvalidArgumentException('Invalid reviewed opening entry.');
            }
            $total = $total->plus(BigInteger::of($entry['minor'])->multipliedBy($type->balanceSign()));
        }
        if ((string) $total !== (string) $data['balance_minor']) {
            throw new InvalidArgumentException('Opening entries do not explain the account balance.');
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $data['posted_on']);
        if (
            !$date || $date->format('Y-m-d') !== $data['posted_on']
            || !is_string($data['reference']) || !preg_match('/^[A-Z0-9][A-Z0-9._\/-]{0,79}$/D', $data['reference'])
            || (($data['journal_id'] === null) !== ($data['balance_minor'] === 0))
        ) {
            throw new InvalidArgumentException('Invalid opening journal.');
        }
        if ($data['journal_id'] !== null) {
            new EntityId($data['journal_id']);
        }
    }

    /** @return list<LedgerLine> */
    public static function lines(array $data): array
    {
        self::validate($data);
        if ($data['balance_minor'] === 0) {
            return [];
        }
        return [
            new LedgerLine(new EntityId($data['receivable']['id']), new Money(
                $data['balance_minor'],
                $data['currency']
            )),
            new LedgerLine(new EntityId($data['counterpart']['id']), new Money(
                -$data['balance_minor'],
                $data['currency']
            )),
        ];
    }
}
