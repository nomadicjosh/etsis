<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Aid\ValueObject\PellCashPaymentRules;
use Domain\Aid\ValueObject\PellCashProgramReturnRules;
use Domain\Aid\ValueObject\PellCashReceipt;
use Domain\Aid\ValueObject\PellCashReissueRules;
use Domain\Aid\ValueObject\PellCashRestorationRules;
use Domain\Aid\ValueObject\PellCashRules;
use Domain\Aid\ValueObject\PellReceipt;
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

/** Actual individually allocated G5 returns and source-bound Pell reductions; no federal acceptance is inferred. */
final readonly class PellCashProgramReturnService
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
        int $awardVersion,
        #[\SensitiveParameter] array $input
    ): string {
        return LedgerSchema::hash([
            $student->value, $year, $id->value, $version, $accountVersion, $awardVersion, $input,
        ]);
    }

    private static function basisHash(#[\SensitiveParameter] array $r): string
    {
        return LedgerSchema::hash([$r['scope'], $r['parent']['definition'], $r['cash']['state'],
            $r['account']->playhead(), $r['account']->entries(), $r['accounting']]);
    }

    private function choices(#[\SensitiveParameter] array $r): array
    {
        $result = [];
        $p = $r['cash']['state']['payment'];
        foreach ($r['parent']['definition']['financial_actions'] as $a) {
            if ($a['source_id'] !== $p['source_id'] || $a['account_id'] !== $p['account_id']) {
                continue;
            }
            $entry = $r['account']->entry(PellReceipt::forAction(new EntityId($a['id'])));
            if (
                ($entry['pell_award_id'] ?? null) !== $p['award_id'] || $entry['minor'] !== $a['amount_minor'] ||
                $entry['reversed']
            ) {
                throw new CorruptHistoryException();
            }
            $this->control->sourceBasis($p['account_id'], $entry['operation_id'], 'USD');
            $available = $a['amount_minor'] - $entry['pell_returned_minor'];
            if ($available > 0) {
                $result[] = ['id' => $a['id'], 'original_minor' => $a['amount_minor'], 'available_minor' => $available,
                    'posted_on' => $a['posted_on'], 'counterpart' => $a['counterpart']];
            }
        }
        return $result;
    }

    public function context(EntityId $student, int $year, EntityId $id): array
    {
        return $this->transactions->run(function () use ($student, $year, $id): array {
            $r = $this->cash->paymentBasis($student, $year, $id, true);
            $credits = $this->choices($r);
            $this->audit->record(new EntityId($r['scope']['actor_id']), 'pell_cash.program_return_context_read', $id);
            $after = $this->cash->paymentBasis($student, $year, $id, true);
            if (
                self::basisHash($r) !== self::basisHash($after) ||
                LedgerSchema::hash([$credits, $r['assets']]) !==
                    LedgerSchema::hash([$this->choices($after), $after['assets']])
            ) {
                throw new ConcurrentModificationException();
            }
            $p = $r['cash']['state']['payment'];
            $today = $this->clock->now()->setTimezone(new \DateTimeZone(PellCashPaymentRules::issueTimezone($p)))
                ->format('Y-m-d');
            $original = array_column($p['cash_before']['lots'], null, 'id');
            $lots = [];
            foreach (PellCashReissueRules::available($r['cash']['state'], $today) as $key => $minor) {
                $lots[] = ['id' => $key, 'amount_minor' => $minor, 'created_on' => $original[$key]['created_on'],
                    'due_on' => $original[$key]['due_on']];
            }
            return $r['inventory'] + ['version' => $r['cash']['version'], 'award_version' => $r['parent']['version'],
                'payment_id' => $id->value, 'source_id' => $p['source_id'], 'posted_on' => $r['accounting']['date'],
                'timezone' => $r['accounting']['timezone'],
                'original_timezone' => PellCashPaymentRules::issueTimezone($p),
                'original_on' => PellCashPaymentRules::issueOn($p), 'original_today' => $today,
                'return_due_on' => PellCashPaymentRules::returnDueOn($r['cash']['state']), 'assets' => $r['assets'],
                'original_allocations' => $lots, 'credit_choices' => $credits,
                'available_minor' => min(
                    array_sum(array_column($lots, 'amount_minor')),
                    array_sum(array_column($credits, 'available_minor'))
                )];
        });
    }

    private function proposal(
        EntityId $student,
        int $year,
        EntityId $id,
        int $version,
        int $accountVersion,
        int $awardVersion,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason
    ): array {
        LedgerSchema::keys($input, ['amount_minor', 'on', 'settled_on', 'reference', 'transfer_reference',
            'grant_reference', 'asset_id', 'requirements_reference', 'qualifications', 'cash',
            'allocations', 'credit_allocations']);
        SapRules::text($reason, 1000, multiline: true);
        $r = $this->cash->paymentBasis($student, $year, $id, true);
        if ($accountVersion >= 2000 || $version >= 32) {
            throw new \Domain\Shared\EventSourcing\HistoryReadLimitException();
        }
        if (
            $r['account']->playhead() !== $accountVersion || $r['cash']['version'] !== $version ||
            $r['parent']['version'] !== $awardVersion
        ) {
            throw new ConcurrentModificationException();
        }
        $movement = PellCashPaymentRules::programReturnId($input['reference']);
        if (
            $this->payments->load(PellCashPaymentRules::id($input['reference'])) !== null ||
            $this->control->postedJournal((string) PellCashReceipt::programReturnJournalId($movement)) !== null
        ) {
            throw new ConcurrentModificationException(trans('Reconcile the existing G5 return allocation first.'));
        }
        $choices = array_column($this->choices($r), null, 'id');
        $allocations = PellCashRestorationRules::allocations($input['credit_allocations'], false);
        $credits = [];
        $liabilities = [];
        foreach ($allocations as $key => $minor) {
            $row = $choices[$key] ?? throw new \InvalidArgumentException(
                trans('Select an actual remaining Pell credit.')
            );
            $liability = $this->control->records->account($row['counterpart']['id']);
            if (
                $minor > $row['available_minor'] || $liability === null ||
                $liability['currency'] !== 'USD' || $liability['kind'] !== 'liability'
            ) {
                throw new \InvalidArgumentException(trans('Retain the actual qualified Pell credit and liability.'));
            }
            $credits[] = ['id' => $key, 'amount_minor' => $minor, 'original_minor' => $row['original_minor'],
                'counterpart' => $row['counterpart']];
            $liabilities[$liability['id']] = $liability;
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
            throw new \InvalidArgumentException(trans('Select the actual approved cash asset used for the G5 return.'));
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
        $a = ['kind' => 'return_program', 'movement_id' => $movement->value, 'payment_id' => $id->value,
            'account_id' => (string) $r['account']->aggregateId(), 'account_position' => $accountVersion,
            'amount_minor' => $input['amount_minor'], 'on' => $input['on'], 'settled_on' => $input['settled_on'],
            'posted_on' => $date, 'reference' => $input['reference'],
            'transfer_reference' => $input['transfer_reference'],
            'grant_reference' => $input['grant_reference'],
            'requirements_reference' => $input['requirements_reference'],
            'qualifications' => $input['qualifications'],
            'asset' => array_intersect_key($asset, array_flip(['id', 'code', 'title'])),
            'accounting' => $accounting, 'cash_input' => $cash, 'cash_before' => $before,
            'allocations' => $input['allocations'], 'credit_allocations' => $credits,
            'return_due_on' => PellCashPaymentRules::returnDueOn($r['cash']['state']),
            'timeliness' => $input['on'] > PellCashPaymentRules::returnDueOn($r['cash']['state'])
                ? 'late' : 'within_window',
            'rules' => PellCashProgramReturnRules::catalog($year)];
        $a['cash_after'] = PellCashProgramReturnRules::after($r['cash']['state'], $a);
        $state = PellCashProgramReturnRules::apply($r['cash']['state'], $a);
        $zone = new \DateTimeZone(PellCashPaymentRules::issueTimezone($r['cash']['state']['payment']));
        $today = $this->clock->now()->setTimezone($zone)->format('Y-m-d');
        if ($a['on'] > $today || $a['settled_on'] !== null && $a['settled_on'] > $today) {
            throw new \InvalidArgumentException(trans('Record only actual G5 return and known bank dates.'));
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
            'input_hash' => self::inputHash($student, $year, $id, $version, $accountVersion, $awardVersion, $input),
            'basis_hash' => LedgerSchema::hash([self::basisHash($r), $liabilities])],
            'after_state' => $state, 'liabilities' => $liabilities];
    }

    public function review(
        EntityId $student,
        int $year,
        EntityId $id,
        int $version,
        int $accountVersion,
        int $awardVersion,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason
    ): array {
        return $this->transactions->run(function () use (
            $student,
            $year,
            $id,
            $version,
            $accountVersion,
            $awardVersion,
            $input,
            $reason
): array {
            $r = $this->proposal($student, $year, $id, $version, $accountVersion, $awardVersion, $input, $reason);
            $p = $r['proposal'];
            $actor = new EntityId($r['scope']['actor_id']);
            $op = EntityId::generate();
            $this->audit->record($actor, 'pell_cash.program_return_reviewed', $id);
            $after = $this->proposal($student, $year, $id, $version, $accountVersion, $awardVersion, $input, $reason);
            if (LedgerSchema::hash($p) !== LedgerSchema::hash($after['proposal'])) {
                throw new ConcurrentModificationException();
            }
            return ['proposal' => array_replace($p, ['action' => array_diff_key($p['action'], ['cash_input' => true])]),
                'operation_id' => $op->value, 'review_token' => $this->proof->issue(
                    'pell_cash',
                    'return_program',
                    $id,
                    $actor,
                    $op,
                    LedgerSchema::hash($p)
                )];
        });
    }

    private function receipt(#[\SensitiveParameter] array $r, #[\SensitiveParameter] array $item): void
    {
        $p = PellCashReceipt::fromAction($r['cash']['state']['payment'], $item['action'], $item['event_id']);
        $entry = $r['account']->entry($p->operation());
        if (
            ($entry['pell_program_return_id'] ?? null) !== $p->facts['movement_id'] ||
            $entry['minor'] !== $p->facts['minor'] || $entry['type'] !== 'refund' || $entry['reversed'] ||
            $this->control->records->sourceJournal($p->facts['account_id'], $p->operation()->value) !==
                (string) $p->journalId()
        ) {
            throw new CorruptHistoryException();
        }
        $this->control->sourceBasis($p->facts['account_id'], $p->operation()->value, 'USD');
    }

    public function confirm(
        EntityId $student,
        int $year,
        EntityId $id,
        int $version,
        int $accountVersion,
        int $awardVersion,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token
    ): array {
        return $this->confirmStep(
            false,
            $student,
            $year,
            $id,
            $version,
            $accountVersion,
            $awardVersion,
            $input,
            $reason,
            $operation,
            $token
        );
    }

    /** Reads back an accepted confirm without writing; throws when nothing was accepted. */
    public function confirmed(
        EntityId $student,
        int $year,
        EntityId $id,
        int $version,
        int $accountVersion,
        int $awardVersion,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token
    ): array {
        return $this->confirmStep(
            true,
            $student,
            $year,
            $id,
            $version,
            $accountVersion,
            $awardVersion,
            $input,
            $reason,
            $operation,
            $token
        );
    }

    private function confirmStep(
        bool $replay,
        EntityId $student,
        int $year,
        EntityId $id,
        int $version,
        int $accountVersion,
        int $awardVersion,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token
    ): array {
        return $this->transactions->run(function () use (
            $replay,
            $student,
            $year,
            $id,
            $version,
            $accountVersion,
            $awardVersion,
            $input,
            $reason,
            $operation,
            $token
): array {
            $basis = $this->cash->paymentBasis($student, $year, $id, false);
            $actor = new EntityId($basis['scope']['actor_id']);
            foreach ($basis['cash']['history'] as $h) {
                if ($h['operation_id'] !== $operation->value) {
                    continue;
                }
                if (
                    $h['action']['kind'] !== 'return_program' || $h['version'] !== $version + 1 ||
                    $h['actor_id'] !== $actor->value || $h['reason'] !== $reason ||
                    $h['input_hash'] !== self::inputHash(
                        $student,
                        $year,
                        $id,
                        $version,
                        $accountVersion,
                        $awardVersion,
                        $input
                    )
                ) {
                    throw new AccessDeniedException();
                }
                $p = ['action' => $h['action'], 'reason' => $reason,
                    'input_hash' => $h['input_hash'], 'basis_hash' => $h['basis_hash']];
                $this->proof->validate(
                    $token,
                    'pell_cash',
                    'return_program',
                    $id,
                    $actor,
                    $operation,
                    LedgerSchema::hash($p),
                    true
                );
                $this->receipt($basis, $h);
                if (!$replay) {
                    $this->audit->record($actor, 'pell_cash.program_return_receipt_read', $id);
                }
                $after = $this->cash->paymentBasis($student, $year, $id, false);
                if ($after['scope'] !== $basis['scope']) {
                    throw new ConcurrentModificationException();
                }
                return ['id' => $id->value, 'version' => $h['version'], 'event_id' => $h['event_id']];
            }
            if ($replay) {
                throw new RecordNotFoundException();
            }
            $r = $this->proposal($student, $year, $id, $version, $accountVersion, $awardVersion, $input, $reason);
            $p = $r['proposal'];
            $a = $p['action'];
            $this->proof->validate(
                $token,
                'pell_cash',
                'return_program',
                $id,
                $actor,
                $operation,
                LedgerSchema::hash($p)
            );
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
            $this->audit->record($actor, 'pell_cash.program_returned', $id);
            $after = $this->cash->paymentBasis($student, $year, $id, true);
            $this->receipt($after, ['action' => $a, 'event_id' => $saved['event_id']]);
            $entries = array_values(array_filter($after['account']->entries(), static fn(array $e): bool =>
                $e['operation_id'] !== $receipt->operation()->value));
            $reductions = [];
            foreach ($a['credit_allocations'] as $row) {
                $reductions[PellReceipt::forAction(new EntityId($row['id']))->value] = $row['amount_minor'];
            }
            foreach ($entries as &$e) {
                if (isset($reductions[$e['operation_id']])) {
                    $e['pell_returned_minor'] -= $reductions[$e['operation_id']];
                }
            }
            unset($e);
            $liabilities = [];
            foreach ($r['liabilities'] as $key => $row) {
                $liabilities[$key] = $this->control->records->account($key);
            }
            $expected = $r['accounting'];
            $expected['period_position']++;
            $asset = $this->control->records->account($a['asset']['id']);
            if (
                $after['scope'] !== $r['scope'] || $after['cash']['version'] !== $version + 1 ||
                LedgerSchema::hash($after['cash']['state']) !== LedgerSchema::hash($r['after_state']) ||
                $after['parent']['version'] !== $awardVersion ||
                LedgerSchema::hash($after['parent']['definition']) !== LedgerSchema::hash($r['parent']['definition']) ||
                $after['account']->playhead() !== $accountVersion + 1 ||
                $after['account']->balance()->minor !== $balance + $a['amount_minor'] ||
                LedgerSchema::hash($entries) !== $beforeEntries ||
                LedgerSchema::hash($after['accounting']) !== LedgerSchema::hash($expected) ||
                LedgerSchema::hash($liabilities) !== LedgerSchema::hash($r['liabilities']) ||
                $asset === null || $asset['currency'] !== 'USD' || $asset['kind'] !== 'asset' ||
                LedgerSchema::hash(array_intersect_key($asset, array_flip(['id', 'code', 'title']))) !==
                    LedgerSchema::hash($a['asset'])
            ) {
                throw new ConcurrentModificationException();
            }
            $this->proof->validate(
                $token,
                'pell_cash',
                'return_program',
                $id,
                $actor,
                $operation,
                LedgerSchema::hash($p)
            );
            return $saved;
        });
    }
}
