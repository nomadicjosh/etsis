<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Aid\ValueObject\PellCashPaymentRules;
use Domain\Aid\ValueObject\PellCashRestorationRules;
use Domain\Aid\ValueObject\PellCashReceipt;
use Domain\Aid\ValueObject\PellCashRules;
use Domain\Aid\ValueObject\SapRules;
use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\Repository\AccountRepository;
use Domain\Finance\Service\LedgerControl;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Finance\ValueObject\Money;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Service\Clock;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** Restores available funds through distinct actual bank returns or qualified unclaimed-check cancellation. */
final readonly class PellCashRestorationService
{
    public function __construct(
        private PellRecipientCashService $cash,
        private PellCashPaymentLedger $payments,
        private AccountRepository $accounts,
        private LedgerControl $control,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private ReviewProof $proof
    ) {
    }

    private static function inputHash(
        EntityId $student,
        int $year,
        EntityId $id,
        int $version,
        int $accountVersion,
        #[\SensitiveParameter] array $input,
        string $kind
    ): string {
        return LedgerSchema::hash([$student->value, $year, $id->value, $version, $accountVersion, $input, $kind]);
    }

    private static function basisHash(#[\SensitiveParameter] array $r): string
    {
        return LedgerSchema::hash([$r['scope'], $r['parent']['definition'], $r['cash']['state'],
            $r['account']->playhead(), $r['account']->entries(), $r['accounting']]);
    }

    private function assets(#[\SensitiveParameter] array $r, string $kind): array
    {
        if ($kind !== 'void_check') {
            return $r['assets'];
        }
        PellCashRestorationRules::voidable($r['cash']['state']);
        $asset = $this->control->records->account($r['cash']['state']['payment']['asset']['id']);
        if ($asset === null || $asset['kind'] !== 'asset' || $asset['currency'] !== 'USD') {
            throw new CorruptHistoryException();
        }
        return ['items' => [array_intersect_key($asset, array_flip(['id', 'code', 'title']))], 'next_after' => null];
    }

    public function context(EntityId $student, int $year, EntityId $id, string $kind = 'restore'): array
    {
        return $this->transactions->run(function () use ($student, $year, $id, $kind): array {
            PellCashRestorationRules::qualifications($kind);
            $r = $this->cash->paymentBasis($student, $year, $id, true);
            $assets = $this->assets($r, $kind);
            $this->audit->record(
                new EntityId($r['scope']['actor_id']),
                $kind === 'void_check' ? 'pell_cash.check_void_context_read' : 'pell_cash.restoration_context_read',
                $id
            );
            $after = $this->cash->paymentBasis($student, $year, $id, true);
            if (
                self::basisHash($r) !== self::basisHash($after) ||
                LedgerSchema::hash($assets) !== LedgerSchema::hash($this->assets($after, $kind))
            ) {
                throw new ConcurrentModificationException();
            }
            $p = $r['cash']['state']['payment'];
            $available = PellCashRestorationRules::allocations($p['allocations'], false);
            foreach ($r['cash']['state']['restorations'] as $old) {
                foreach ($old['allocations'] as $row) {
                    $available[$row['id']] -= $row['amount_minor'];
                }
            }
            $lots = array_column($p['cash_before']['lots'], null, 'id');
            $original = [];
            foreach ($available as $key => $minor) {
                if ($minor > 0) {
                    $original[] = ['id' => $key, 'created_on' => $lots[$key]['created_on'],
                    'amount_minor' => $minor, 'due_on' => $lots[$key]['due_on']];
                }
            }
            return $r['inventory'] + ['payment_id' => $id->value, 'source_id' => $p['source_id'],
                'version' => $r['cash']['version'], 'posted_on' => $r['accounting']['date'],
                'timezone' => $r['accounting']['timezone'], 'original_on' => PellCashPaymentRules::issueOn($p),
                'original_timezone' => PellCashPaymentRules::issueTimezone($p), 'original_today' => $this->clock->now()
                    ->setTimezone(new \DateTimeZone(PellCashPaymentRules::issueTimezone($p)))->format('Y-m-d'),
                'original_minor' => $p['amount_minor'], 'restored_minor' => $r['cash']['state']['restored_minor'],
                'original_allocations' => $original, 'assets' => $assets,
                ...($kind === 'void_check' ? ['unclaimed_due_on' => $r['cash']['state']['unclaimed_due_on'],
                    'pickup_due_on' => $r['cash']['state']['pickup_due_on'], 'original_asset' => $p['asset']] : [])];
        });
    }

    private function proposal(
        EntityId $student,
        int $year,
        EntityId $id,
        int $version,
        int $accountVersion,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        string $kind = 'restore'
    ): array {
        if ($accountVersion >= 2000) {
            throw new \Domain\Shared\EventSourcing\HistoryReadLimitException();
        }
        LedgerSchema::keys($input, ['amount_minor', 'on', 'reference', 'asset_id', 'requirements_reference',
            'qualifications', 'cash', 'allocations', 'reinstated',
            ...($kind === 'void_check' ? ['unclaimed_on', 'void_method', 'policy_due_on'] : [])]);
        PellCashRestorationRules::qualifications($kind);
        SapRules::text($reason, 1000, multiline: true);
        $r = $this->cash->paymentBasis($student, $year, $id, true);
        if ($r['cash']['version'] !== $version || $version >= 32 || $r['account']->playhead() !== $accountVersion) {
            throw new ConcurrentModificationException();
        }
        $movement = PellCashRestorationRules::movement($kind, $input['reference']);
        $journal = $kind === 'void_check' ? PellCashReceipt::checkVoidJournalId($movement)
        : PellCashReceipt::restorationJournalId($movement);
        if ($this->control->postedJournal((string) $journal) !== null) {
            throw new ConcurrentModificationException(
                trans('Reconcile the existing actual recovery allocation first.')
            );
        }
        $accounting = $r['accounting'];
        $date = $accounting['date'];
        unset($accounting['date']);
        $asset = $this->control->records->account($input['asset_id']);
        $book = $this->control->book('USD');
        if (
            $asset === null || $asset['currency'] !== 'USD' || $asset['kind'] !== 'asset' ||
            $asset['id'] === $book['definition']['receivable']['id']
        ) {
            throw new \InvalidArgumentException(trans('Select the actual approved cash asset for this recovery.'));
        }
        $cash = PellCashSources::input($r['account'], $input['cash'], $r['period'], $date);
        $before = PellCashRules::position($cash, PellCashRules::catalog($year));
        if ($before['account_balance_minor'] !== (string) $r['account']->balance()->minor) {
            throw new CorruptHistoryException();
        }
        $previous = $this->payments->position($r['parent'], (string) $r['account']->aggregateId());
        if ($previous !== null) {
            PellCashSources::retainLots($previous['cash_after'], $before);
        }
        $a = ['kind' => $kind, 'movement_id' => $movement->value,
            'payment_id' => $id->value, 'on' => $input['on'], 'posted_on' => $date, 'reference' => $input['reference'],
            'requirements_reference' => $input['requirements_reference'], 'qualifications' => $input['qualifications'],
            'account_id' => (string) $r['account']->aggregateId(), 'account_position' => $accountVersion,
            'amount_minor' => $input['amount_minor'], 'asset' => array_intersect_key(
                $asset,
                array_flip(['id', 'code', 'title'])
            ),
            'accounting' => $accounting, 'cash_input' => $cash, 'cash_before' => $before,
            'allocations' => $input['allocations'], 'reinstated' => $input['reinstated'],
            'rules' => PellCashPaymentRules::catalog($year),
            ...($kind === 'void_check' ? ['unclaimed_on' => $input['unclaimed_on'],
                'void_method' => $input['void_method'], 'policy_due_on' => $input['policy_due_on'],
                'return_due_on' => PellCashRestorationRules::voidDeadline(
                    $r['cash']['state'],
                    $input['policy_due_on']
                )] : [])];
        $a['cash_after'] = PellCashRestorationRules::after($r['cash']['state'], $a);
        $state = PellCashRestorationRules::apply($r['cash']['state'], $a);
        $zone = new \DateTimeZone(PellCashPaymentRules::issueTimezone($r['cash']['state']['payment']));
        $on = $this->clock->now()->setTimezone($zone)->format('Y-m-d');
        if ($a['on'] > $on) {
            throw new \InvalidArgumentException(trans('Record only an actual fund recovery effective by today.'));
        }
        $receipt = PellCashReceipt::fromAction($r['cash']['state']['payment'], $a, $id->value);
        $trial = clone $r['account'];
        $trial->post(
            $receipt->operation(),
            $receipt->type(),
            new Money($a['amount_minor'], 'USD'),
            new EntityId($r['scope']['actor_id']),
            source: $receipt->accountSource()
        );
        $trial->assertCaptureBudget();
        return $r + ['proposal' => ['action' => $a, 'reason' => $reason,
            'input_hash' => self::inputHash($student, $year, $id, $version, $accountVersion, $input, $kind),
            'basis_hash' => self::basisHash($r)], 'after_state' => $state];
    }

    public function review(
        EntityId $student,
        int $year,
        EntityId $id,
        int $version,
        int $accountVersion,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        string $kind = 'restore'
    ): array {
        return $this->transactions->run(function () use (
            $student,
            $year,
            $id,
            $version,
            $accountVersion,
            $input,
            $reason,
            $kind
        ): array {
            $r = $this->proposal($student, $year, $id, $version, $accountVersion, $input, $reason, $kind);
            $p = $r['proposal'];
            $actor = new EntityId($r['scope']['actor_id']);
            $operation = EntityId::generate();
            $this->audit->record(
                $actor,
                $kind === 'void_check' ? 'pell_cash.check_void_reviewed' : 'pell_cash.restoration_reviewed',
                $id
            );
            $after = $this->proposal($student, $year, $id, $version, $accountVersion, $input, $reason, $kind);
            if (LedgerSchema::hash($p) !== LedgerSchema::hash($after['proposal'])) {
                throw new ConcurrentModificationException();
            }
            return ['proposal' => array_replace($p, ['action' => array_diff_key($p['action'], ['cash_input' => true])]),
                'operation_id' => $operation->value, 'review_token' => $this->proof->issue(
                    'pell_cash',
                    $kind,
                    $id,
                    $actor,
                    $operation,
                    LedgerSchema::hash($p)
                )];
        });
    }

    private function verifyReceipt(#[\SensitiveParameter] array $r, #[\SensitiveParameter] array $item): void
    {
        $receipt = PellCashReceipt::fromAction($r['cash']['state']['payment'], $item['action'], $item['event_id']);
        $entry = $r['account']->entry($receipt->operation());
        if (
            ($entry[$receipt->marker()] ?? null) !== $receipt->facts['movement_id'] ||
            $entry['minor'] !== $receipt->facts['minor'] || $entry['type'] !== 'payment' || $entry['reversed'] ||
            $this->control->records->sourceJournal($receipt->facts['account_id'], $receipt->operation()->value) !==
                (string) $receipt->journalId()
        ) {
            throw new CorruptHistoryException();
        }
        $this->control->sourceBasis($receipt->facts['account_id'], $receipt->operation()->value, 'USD');
    }

    public function confirm(
        EntityId $student,
        int $year,
        EntityId $id,
        int $version,
        int $accountVersion,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token,
        string $kind = 'restore'
    ): array {
        return $this->confirmStep(
            false,
            $student,
            $year,
            $id,
            $version,
            $accountVersion,
            $input,
            $reason,
            $operation,
            $token,
            $kind
        );
    }

    /** Reads back an accepted confirm without writing; throws when nothing was accepted. */
    public function confirmed(
        EntityId $student,
        int $year,
        EntityId $id,
        int $version,
        int $accountVersion,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token,
        string $kind = 'restore'
    ): array {
        return $this->confirmStep(
            true,
            $student,
            $year,
            $id,
            $version,
            $accountVersion,
            $input,
            $reason,
            $operation,
            $token,
            $kind
        );
    }

    private function confirmStep(
        bool $replay,
        EntityId $student,
        int $year,
        EntityId $id,
        int $version,
        int $accountVersion,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token,
        string $kind = 'restore'
    ): array {
        return $this->transactions->run(function () use (
            $replay,
            $student,
            $year,
            $id,
            $version,
            $accountVersion,
            $input,
            $reason,
            $operation,
            $token,
            $kind
        ): array {
            PellCashRestorationRules::qualifications($kind);
            $basis = $this->cash->paymentBasis($student, $year, $id, false);
            $actor = new EntityId($basis['scope']['actor_id']);
            foreach ($basis['cash']['history'] as $item) {
                if ($item['operation_id'] !== $operation->value) {
                    continue;
                }
                if (
                    $item['action']['kind'] !== $kind || $item['version'] !== $version + 1 ||
                    $item['actor_id'] !== $actor->value || $item['reason'] !== $reason ||
                    $item['input_hash'] !== self::inputHash(
                        $student,
                        $year,
                        $id,
                        $version,
                        $accountVersion,
                        $input,
                        $kind
                    )
                ) {
                    throw new AccessDeniedException();
                }
                $p = ['action' => $item['action'], 'reason' => $reason, 'input_hash' => $item['input_hash'],
                    'basis_hash' => $item['basis_hash']];
                $this->proof->validate(
                    $token,
                    'pell_cash',
                    $kind,
                    $id,
                    $actor,
                    $operation,
                    LedgerSchema::hash($p),
                    true
                );
                $this->verifyReceipt($basis, $item);
                if (!$replay) {
                    $this->audit->record(
                        $actor,
                        $kind === 'void_check'
                            ? 'pell_cash.check_void_receipt_read'
                            : 'pell_cash.restoration_receipt_read',
                        $id
                    );
                }
                $after = $this->cash->paymentBasis($student, $year, $id, false);
                if ($after['scope'] !== $basis['scope']) {
                    throw new ConcurrentModificationException();
                }
                return ['id' => $id->value, 'version' => $item['version'], 'event_id' => $item['event_id']];
            }
            if ($replay) {
                throw new RecordNotFoundException();
            }
            $r = $this->proposal($student, $year, $id, $version, $accountVersion, $input, $reason, $kind);
            $p = $r['proposal'];
            $a = $p['action'];
            $this->proof->validate($token, 'pell_cash', $kind, $id, $actor, $operation, LedgerSchema::hash($p));
            $context = new EventContext($actor, $this->clock->now(), $operation, $operation, reason: $reason);
            $saved = $this->payments->record($id, $version, $a, $p['basis_hash'], $p['input_hash'], $context);
            $receipt = PellCashReceipt::fromAction($r['cash']['state']['payment'], $a, $saved['event_id']);
            $account = $r['account'];
            $beforeEntries = LedgerSchema::hash($account->entries());
            $balance = $account->balance()->minor;
            $account->post(
                $receipt->operation(),
                $receipt->type(),
                new Money($a['amount_minor'], 'USD'),
                $actor,
                source: $receipt->accountSource()
            );
            $this->accounts->save($account, $context);
            $this->audit->record($actor, $kind === 'void_check' ? 'pell_cash.check_voided' : 'pell_cash.restored', $id);
            $after = $this->cash->paymentBasis($student, $year, $id, true);
            $this->verifyReceipt($after, ['action' => $a, 'event_id' => $saved['event_id']]);
            $expectedAccounting = $r['accounting'];
            $expectedAccounting['period_position']++;
            $entries = array_values(array_filter($after['account']->entries(), static fn(array $e): bool =>
                $e['operation_id'] !== $receipt->operation()->value));
            // Net the original outgoing check/payment by the actual recovery; retain its separate provenance.
            foreach ($entries as &$entry) {
                if (($entry['pell_cash_payment_id'] ?? null) === $id->value && $entry['type'] === 'refund') {
                    $entry['returned_minor'] -= $a['amount_minor'];
                }
            }
            unset($entry);
            $asset = $this->control->records->account($a['asset']['id']);
            if (
                $after['scope'] !== $r['scope'] ||
                $after['cash']['version'] !== $version + 1 ||
                LedgerSchema::hash($after['cash']['state']) !== LedgerSchema::hash($r['after_state']) ||
                LedgerSchema::hash($after['parent']['definition']) !== LedgerSchema::hash($r['parent']['definition']) ||
                $after['account']->playhead() !== $accountVersion + 1 ||
                    $after['account']->balance()->minor !== $balance - $a['amount_minor'] ||
                LedgerSchema::hash($entries) !== $beforeEntries ||
                LedgerSchema::hash($after['accounting']) !== LedgerSchema::hash($expectedAccounting) ||
                $asset === null ||
                $asset['kind'] !== 'asset' ||
                $asset['currency'] !== 'USD' ||
                LedgerSchema::hash(array_intersect_key($asset, array_flip(['id', 'code',
                    'title']))) !== LedgerSchema::hash($a['asset'])
            ) {
                throw new ConcurrentModificationException();
            }
            $this->proof->validate($token, 'pell_cash', $kind, $id, $actor, $operation, LedgerSchema::hash($p));
            return $saved;
        });
    }
}
