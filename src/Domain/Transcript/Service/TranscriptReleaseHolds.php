<?php

declare(strict_types=1);

namespace Domain\Transcript\Service;

use Domain\Finance\Repository\AccountRepository;
use Domain\Finance\ValueObject\AccountId;
use Domain\Office\Repository\OfficeRepository;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Service\RestrictionLedger;
use Domain\Transcript\Repository\TranscriptHoldRepository;
use Domain\Transcript\ValueObject\TranscriptHoldRules;

/**
 * Applies the institution's transcript hold rules to current facts: active holds with a listed code and the balance
 * due in the rule's currency, read from the student's accounts. Internal port: callers authorize and lock.
 */
final readonly class TranscriptReleaseHolds
{
    public function __construct(
        private RestrictionLedger $restrictions,
        private AccountRepository $accounts,
        private OfficeRepository $offices,
        private TranscriptHoldRepository $records,
        private Clock $clock,
    ) {
    }

    /**
     * What holds this official transcript now, in a stable order. Empty when nothing does.
     *
     * @return list<array<string,mixed>>
     */
    public function evaluate(
        EntityId $student,
        EntityId $person,
        TranscriptHoldRules $rules,
        ?HistoryReadBudget $budget = null,
    ): array {
        if (!$rules->configured()) {
            return [];
        }
        $budget ??= new HistoryReadBudget();
        $items = [];
        foreach ($this->restrictions->activeHolds($person, $this->clock->now(), $rules->holdCodes, $budget) as $hold) {
            $office = null;
            if ($hold['office_id'] !== null) {
                $name = trim((string) ($this->offices->office(new EntityId($hold['office_id']))['name'] ?? ''));
                $office = $name === '' ? null : $name;
            }
            $items[] = ['rule' => 'hold', 'hold_id' => $hold['id'], 'code' => $hold['code'], 'office' => $office];
        }
        $limit = $rules->balanceLimit;
        if ($limit !== null) {
            $due = 0;
            foreach ($this->records->accounts($student, $limit['currency']) as $id) {
                $account = $this->accounts->get(new AccountId($id), $budget);
                if (
                    $account->studentId()->value !== $student->value
                    || $account->balance()->currency !== $limit['currency']
                ) {
                    throw new CorruptHistoryException();
                }
                // Credit on one account is not applied to another; only amounts owed count, as on the portal.
                $due += max(0, $account->balance()->minor);
            }
            if ($due > $limit['amount_minor']) {
                $items[] = [
                    'rule' => 'balance',
                    'due_minor' => $due,
                    'limit_minor' => $limit['amount_minor'],
                    'currency' => $limit['currency'],
                ];
            }
        }
        $budget->checkTime();
        return $items;
    }

    /**
     * What the student may see: which office to contact or that a balance is due. No codes, amounts, notes or
     * reasons.
     *
     * @param list<array<string,mixed>> $items
     * @return list<array{rule:string,office:?string}>
     */
    public static function forOwner(array $items): array
    {
        $owner = [];
        foreach ($items as $item) {
            $entry = $item['rule'] === 'hold'
            ? ['rule' => 'hold', 'office' => $item['office']]
            : ['rule' => 'balance', 'office' => null];
            if (!in_array($entry, $owner, true)) {
                $owner[] = $entry;
            }
        }
        return $owner;
    }

    /**
     * Validate a retained evaluation without consulting today's facts.
     *
     * @param mixed $items
     */
    public static function validate(mixed $items): void
    {
        if (!is_array($items) || !array_is_list($items) || count($items) > 60) {
            throw new CorruptHistoryException();
        }
        foreach ($items as $item) {
            $valid = is_array($item) && match ($item['rule'] ?? null) {
                'hold' => count($item) === 4 && is_string($item['hold_id'] ?? null)
                && is_string($item['code'] ?? null)
                && (($item['office'] ?? null) === null || is_string($item['office'])),
                'balance' => count($item) === 4 && is_int($item['due_minor'] ?? null)
                && is_int($item['limit_minor'] ?? null) && $item['due_minor'] > $item['limit_minor']
                && is_string($item['currency'] ?? null),
                default => false,
            };
            if (!$valid) {
                throw new CorruptHistoryException();
            }
            if ($item['rule'] === 'hold') {
                new EntityId($item['hold_id']);
            }
        }
    }
}
