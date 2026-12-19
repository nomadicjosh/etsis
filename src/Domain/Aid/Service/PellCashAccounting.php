<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Aid\ValueObject\PellCashPaymentRules;
use Domain\Aid\ValueObject\PellCashReceipt;
use Domain\Finance\Repository\AccountRepository;
use Domain\Finance\Service\LedgerControl;
use Domain\Finance\ValueObject\AccountId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\ValueObject\EntityId;

/** Internal paired-money verification after the calling workflow establishes its current authority. */
final readonly class PellCashAccounting
{
    public function __construct(private AccountRepository $accounts, private LedgerControl $control)
    {
    }

    public function account(#[\SensitiveParameter] array $cash): \Domain\Finance\StudentAccount
    {
        $p = $cash['state']['payment'];
        try {
            $account = $this->accounts->get(new AccountId($p['account_id']), new HistoryReadBudget());
            $entry = $account->entry(PellCashPaymentRules::operation(new EntityId($cash['id'])));
        } catch (\Domain\Shared\Exception\RecordNotFoundException) {
            throw new CorruptHistoryException();
        }
        if (
            $account->studentId()->value !== $p['student_id']
                || $account->termId()->value !== $p['cash_input']['period_id']
            || $account->balance()->currency !== 'USD'
            || ($entry['pell_cash_payment_id'] ?? null) !== $cash['id']
            || $entry['minor'] !== $p['amount_minor']
            || $entry['reversed']
        ) {
            throw new CorruptHistoryException();
        }
        $this->control->sourceBasis(
            $p['account_id'],
            PellCashPaymentRules::operation(new EntityId($cash['id']))->value,
            'USD'
        );
        foreach ($cash['history'] as $item) {
            if (in_array($item['action']['kind'], ['return_bank_recovered', 'return_bank_retry'], true)) {
                \Domain\Aid\Finance\AidSourceLedger::of($this->control)
                    ->verifyReturnBankJournal($cash, $item, $this->control);
                continue;
            }
            if (!in_array($item['action']['kind'], ['restore', 'void_check', 'return_program'], true)) {
                continue;
            }
            $receipt = PellCashReceipt::fromAction($p, $item['action'], $item['event_id']);
            $marker = $receipt->marker();
            try {
                $restored = $account->entry($receipt->operation());
            } catch (\Domain\Shared\Exception\RecordNotFoundException) {
                throw new CorruptHistoryException();
            }
            if (
                ($restored[$marker] ?? null) !== $receipt->facts['movement_id'] ||
                $restored['minor'] !== $receipt->facts['minor'] || $restored['type'] !== $receipt->type()->value ||
                $restored['reversed'] || $this->control->records->sourceJournal(
                    $p['account_id'],
                    $receipt->operation()->value
                ) !== (string) $receipt->journalId()
            ) {
                throw new CorruptHistoryException();
            }
            $this->control->sourceBasis($p['account_id'], $receipt->operation()->value, 'USD');
        }
        return $account;
    }
}
