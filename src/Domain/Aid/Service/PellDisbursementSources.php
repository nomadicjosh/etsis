<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Aid\ValueObject\PellReceipt;
use Domain\Aid\ValueObject\PellCashPaymentRules;
use Domain\Finance\Repository\AccountRepository;
use Domain\Finance\Service\LedgerControl;
use Domain\Finance\ValueObject\AccountId;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\ValueObject\EntityId;

/** Internal financial inventory. The caller authorizes the student read and owns the transaction. */
final readonly class PellDisbursementSources
{
    public function __construct(
        private AccountRepository $accounts,
        private LedgerControl $control,
        private PellCashPaymentLedger $cash
    ) {
    }

    public function capture(#[\SensitiveParameter] array $parent): array
    {
        $d = $parent['definition'];
        $budget = new HistoryReadBudget(maximumEvents: 4096, maximumBytes: 8388608, maximumMilliseconds: 4000);
        $accounts = $positions = [];
        $items = [];
        foreach ($d['financial_actions'] as $a) {
            $account = $accounts[$a['account_id']] ??= $this->accounts->get(new AccountId($a['account_id']), $budget);
            $period = $a['authorization']['period'];
            if (
                $period['source']['id'] !== $a['source_id'] || $account->studentId()->value !== $d['student_id'] ||
                $account->termId()->value !== $period['source']['period_id'] || $account->balance()->currency !== 'USD'
            ) {
                throw new CorruptHistoryException();
            }
            $operation = PellReceipt::forAction(new EntityId($a['id']));
            try {
                $entry = $account->entry($operation);
            } catch (\Domain\Shared\Exception\RecordNotFoundException) {
                throw new CorruptHistoryException();
            }
            $basis = $this->control->sourceBasis($a['account_id'], $operation->value, 'USD');
            if (
                ($entry['pell_award_id'] ?? null) !== $parent['id'] || $entry['type'] !== 'payment' ||
                $entry['minor'] !== $a['amount_minor'] || $entry['reversed'] ||
                isset($entry['corrected_by_operation_id']) || $basis['minor'] !== $a['amount_minor'] ||
                $basis['type'] !== 'payment' || $basis['counterpart_id'] !== $a['counterpart']['id']
            ) {
                throw new CorruptHistoryException();
            }
            $positions[$a['account_id']] = ['version' => $account->playhead(),
                'source_hash' => LedgerSchema::hash($account->entries())];
            $items[$a['id']] = ['credit_id' => $a['id'], 'source_id' => $a['source_id'],
                'disbursed_on' => $a['posted_on'], 'timezone' => $a['accounting']['timezone'],
                'period_starts_on' => $period['source']['starts_on'], 'period_ends_on' => $period['source']['ends_on'],
                'gross_minor' => $a['amount_minor'], 'reduced_minor' => 0, 'net_minor' => $a['amount_minor'],
                'reporting_due_on' => $a['cod_reporting_due_on'], 'reductions' => []];
        }
        $payments = $this->cash->forAward($parent);
        foreach ($payments as $payment) {
            (new PellCashAccounting($this->accounts, $this->control))->account($payment);
            foreach ($payment['history'] as $h) {
                if ($h['action']['kind'] !== 'return_program') {
                    continue;
                }
                foreach ($h['action']['credit_allocations'] as $r) {
                    if (!isset($items[$r['id']])) {
                        throw new CorruptHistoryException();
                    }
                    $item = &$items[$r['id']];
                    $item['reduced_minor'] += $r['amount_minor'];
                    $item['net_minor'] -= $r['amount_minor'];
                    $item['reductions'][] = ['event_id' => $h['event_id'], 'amount_minor' => $r['amount_minor'],
                        'effective_on' => $h['action']['on'], 'posted_on' => $h['action']['posted_on'],
                        'timezone' => $h['action']['accounting']['timezone']];
                    unset($item);
                }
            }
        }
        foreach ($items as $id => $item) {
            $action = array_find($d['financial_actions'], static fn(array $a): bool => $a['id'] === $id);
            $entry = $accounts[$action['account_id']]->entry(PellReceipt::forAction(new EntityId($id)));
            if ($item['net_minor'] < 0 || ($entry['pell_returned_minor'] ?? 0) !== $item['reduced_minor']) {
                throw new CorruptHistoryException();
            }
        }
        $financialPayments = [];
        foreach ($payments as $payment) {
            // A later COD reconciliation records no money and cannot change the report's financial source.
            $history = array_values(array_filter(
                $payment['history'],
                static fn(array $h): bool => $h['action']['kind'] !== 'reconcile_cod'
            ));
            $state = null;
            foreach ($history as $h) {
                $state = PellCashPaymentRules::apply($state, $h['action']);
            }
            $financialPayments[] = ['id' => $payment['id'], 'state' => $state, 'history' => $history];
        }
        return ['items' => array_values($items), 'basis_hash' => LedgerSchema::hash([
            $parent['id'], $parent['version'], $d, $positions, $financialPayments
        ])];
    }
}
