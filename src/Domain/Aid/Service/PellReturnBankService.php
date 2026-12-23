<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Aid\ValueObject\PellCashPaymentRules;
use Domain\Aid\ValueObject\PellReturnBankRules;
use Domain\Aid\ValueObject\SapRules;
use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\Journal;
use Domain\Finance\Repository\JournalRepository;
use Domain\Finance\Service\LedgerControl;
use Domain\Finance\ValueObject\JournalId;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Service\Clock;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** Actual G5 bank observations and liability movements retain the original student credit reduction. */
final readonly class PellReturnBankService
{
    public function __construct(
        private PellRecipientCashService $cash,
        private PellCashPaymentLedger $payments,
        private JournalRepository $journals,
        private LedgerControl $control,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private ReviewProof $proof
    ) {
    }

    private static function hashInput(
        EntityId $student,
        int $year,
        EntityId $payment,
        int $version,
        ?int $accountVersion,
        ?int $awardVersion,
        #[\SensitiveParameter] array $input
    ): string {
        return LedgerSchema::hash([$student->value, $year, $payment->value, $version,
            $accountVersion, $awardVersion, $input]);
    }

    private static function basis(#[\SensitiveParameter] array $r): string
    {
        return LedgerSchema::hash([$r['scope'], $r['parent']['definition'], $r['cash']['state'],
            $r['account']->playhead(), $r['account']->entries(), $r['accounting'] ?? null]);
    }

    private static function selected(#[\SensitiveParameter] array $r, EntityId $return): array
    {
        return PellReturnBankRules::timeline($r['cash']['state'])[$return->value]
        ?? throw new \InvalidArgumentException(trans('Select the genuine original Pell program return.'));
    }

    private function today(#[\SensitiveParameter] array $r): string
    {
        return $this->clock->now()->setTimezone(new \DateTimeZone(
            PellCashPaymentRules::issueTimezone($r['cash']['state']['payment'])
        ))->format('Y-m-d');
    }

    private static function choices(#[\SensitiveParameter] array $bank, string $kind, ?EntityId $attempt): array
    {
        $original = array_column($bank['original']['credit_allocations'], null, 'id');
        $rows = [];
        if ($kind === 'return_bank_retry') {
            if ($attempt !== null) {
                throw new \InvalidArgumentException();
            }
            foreach ($bank['recoveries'] as $recovery) {
                foreach ($recovery['unused'] as $credit => $minor) {
                    if ($minor > 0) {
                        $rows[] = ['recovery_id' => $recovery['id'], 'credit_id' => $credit,
                            'available_minor' => $minor, 'on' => $recovery['on'],
                            'counterpart' => $original[$credit]['counterpart']];
                    }
                }
            }
        } else {
            $a = $attempt === null ? null : ($bank['attempts'][$attempt->value] ?? null);
            if ($a === null) {
                throw new \InvalidArgumentException(trans('Select an actual G5 return attempt.'));
            }
            foreach ($a['remaining'] as $credit => $minor) {
                if ($minor > 0) {
                    $rows[] = ['credit_id' => $credit, 'available_minor' => $minor,
                        'counterpart' => $original[$credit]['counterpart']];
                }
            }
        }
        return $rows;
    }

    public function context(
        EntityId $student,
        int $year,
        EntityId $payment,
        EntityId $return,
        string $kind,
        ?EntityId $attempt
    ): array {
        return $this->transactions->run(function () use ($student, $year, $payment, $return, $kind, $attempt): array {
            $financial = PellReturnBankRules::financial($kind);
            $r = $this->cash->paymentBasis($student, $year, $payment, $financial);
            $bank = self::selected($r, $return);
            $choices = self::choices($bank, $kind, $attempt);
            $this->audit->record(new EntityId($r['scope']['actor_id']), 'pell_return_bank.context_read', $payment);
            $after = $this->cash->paymentBasis($student, $year, $payment, $financial);
            if (
                self::basis($r) !== self::basis($after) ||
                LedgerSchema::hash($r['assets'] ?? null) !== LedgerSchema::hash($after['assets'] ?? null)
            ) {
                throw new ConcurrentModificationException();
            }
            return ['payment_id' => $payment->value, 'return_id' => $return->value, 'kind' => $kind,
                'attempt_id' => $attempt?->value, 'version' => $r['cash']['version'],
                'account_version' => $financial ? $r['account']->playhead() : null,
                'award_version' => $financial ? $r['parent']['version'] : null,
                'original_timezone' => PellCashPaymentRules::issueTimezone($r['cash']['state']['payment']),
                'today' => $this->today($r), 'return_due_on' => $bank['original']['return_due_on'],
                'grant_reference' => $bank['original']['grant_reference'],
                'summary' => PellReturnBankRules::summary($bank), 'choices' => $financial ? $choices : [],
                'available_minor' => array_sum(array_column($choices, 'available_minor')),
                'attempt' => $attempt === null ? null : array_diff_key(
                    $bank['attempts'][$attempt->value],
                    ['remaining' => true]
                ),
                ...($financial ? ['posted_on' => $r['accounting']['date'], 'timezone' => $r['accounting']['timezone'],
                    'assets' => $r['assets']] : [])];
        });
    }

    private function proposal(
        EntityId $student,
        int $year,
        EntityId $payment,
        int $version,
        ?int $accountVersion,
        ?int $awardVersion,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason
    ): array {
        $kind = $input['kind'] ?? '';
        $financial = PellReturnBankRules::financial($kind);
        LedgerSchema::keys($input, ['kind', 'return_id', 'attempt_id', 'on', 'reference', 'qualifications',
            ...($financial ? ['amount_minor', 'asset_id', 'allocations', 'requirements_reference'] : []),
            ...($kind === 'return_bank_recovered' ? ['method'] : []),
            ...($kind === 'return_bank_retry' ? ['transfer_reference'] : [])]);
        SapRules::text($reason, 1000, multiline: true);
        $r = $this->cash->paymentBasis($student, $year, $payment, $financial);
        if (
            $r['cash']['version'] !== $version || $version >= 32 ||
            ($financial ? ($accountVersion !== $r['account']->playhead() || $awardVersion !== $r['parent']['version'])
                : ($accountVersion !== null || $awardVersion !== null))
        ) {
            throw new ConcurrentModificationException();
        }
        $bank = self::selected($r, new EntityId($input['return_id']));
        $attempt = $input['attempt_id'] === null ? null : new EntityId($input['attempt_id']);
        $choices = self::choices($bank, $kind, $attempt);
        $a = ['kind' => $kind, 'payment_id' => $payment->value, 'return_id' => $input['return_id'],
            'attempt_id' => $attempt?->value, 'on' => $input['on'],
            'timezone' => PellCashPaymentRules::issueTimezone($r['cash']['state']['payment']),
            'reference' => $input['reference'], 'qualifications' => $input['qualifications'],
            'rules' => PellReturnBankRules::catalog($year)];
        $targets = [];
        if ($financial) {
            $movement = PellReturnBankRules::movement($kind, $input['reference'], $input['method'] ?? null);
            $a += ['movement_id' => $movement->value, 'amount_minor' => $input['amount_minor'],
                'posted_on' => $r['accounting']['date'],
                'accounting' => array_diff_key($r['accounting'], ['date' => true]),
                'requirements_reference' => $input['requirements_reference']];
            if ($kind === 'return_bank_recovered') {
                $a['method'] = $input['method'];
            } else {
                $a['attempt_id'] = $movement->value;
                $a += ['transfer_reference' => $input['transfer_reference'],
                    'grant_reference' => $bank['original']['grant_reference'],
                    'return_due_on' => $bank['original']['return_due_on'],
                    'timeliness' => $input['on'] > $bank['original']['return_due_on'] ? 'late' : 'within_window'];
                if ($this->payments->load(PellCashPaymentRules::id($input['reference'])) !== null) {
                    throw new ConcurrentModificationException(
                        trans('Reconcile the existing outgoing allocation first.')
                    );
                }
            }
            $a['journal_id'] = (string) PellReturnBankRules::journalId($a);
            if ($this->control->postedJournal($a['journal_id']) !== null) {
                throw new ConcurrentModificationException(
                    trans('Reconcile the existing actual bank allocation first.')
                );
            }
            $asset = $this->control->records->account($input['asset_id']);
            $book = $this->control->book('USD');
            if (
                $asset === null || $asset['kind'] !== 'asset' || $asset['currency'] !== 'USD' ||
                $asset['id'] === $book['definition']['receivable']['id']
            ) {
                throw new \InvalidArgumentException(trans('Select the actual approved bank cash asset.'));
            }
            $targets[$asset['id']] = $asset;
            $a['asset'] = array_intersect_key($asset, array_flip(['id', 'code', 'title']));
            PellReturnBankRules::rows($input['allocations'], $kind === 'return_bank_retry', false);
            $a['allocations'] = [];
            foreach ($input['allocations'] as $row) {
                $choice = array_find($choices, static fn(array $c): bool => $c['credit_id'] === $row['credit_id'] &&
                    ($c['recovery_id'] ?? null) === ($row['recovery_id'] ?? null));
                if ($choice === null || $row['amount_minor'] > $choice['available_minor']) {
                    throw new \InvalidArgumentException(trans('Select only genuine unused original bank allocations.'));
                }
                $liability = $this->control->records->account($choice['counterpart']['id']);
                if ($liability === null || $liability['kind'] !== 'liability' || $liability['currency'] !== 'USD') {
                    throw new \InvalidArgumentException(trans('Retain the original qualified Pell liability.'));
                }
                $targets[$liability['id']] = $liability;
                $a['allocations'][] = $row + ['counterpart' => $choice['counterpart']];
            }
        }
        $state = PellReturnBankRules::apply($r['cash']['state'], $a);
        if ($a['on'] > $this->today($r)) {
            throw new \InvalidArgumentException(trans('Record only actual bank outcomes or transfers by today.'));
        }
        if ($financial) {
            Journal::post(
                new JournalId($a['journal_id']),
                PellReturnBankRules::journalReference($a),
                new \DateTimeImmutable($a['posted_on']),
                PellReturnBankRules::lines($a),
                new EntityId($r['scope']['actor_id']),
                PellReturnBankRules::accounting($a, $payment->value)
            );
        }
        return $r + ['proposal' => ['action' => $a, 'reason' => $reason,
            'input_hash' => self::hashInput(
                $student,
                $year,
                $payment,
                $version,
                $accountVersion,
                $awardVersion,
                $input
            ),
            'basis_hash' => LedgerSchema::hash([self::basis($r), $targets])],
                'after_state' => $state, 'targets' => $targets];
    }

    public function review(
        EntityId $student,
        int $year,
        EntityId $payment,
        int $version,
        ?int $accountVersion,
        ?int $awardVersion,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason
    ): array {
        return $this->transactions->run(function () use (
            $student,
            $year,
            $payment,
            $version,
            $accountVersion,
            $awardVersion,
            $input,
            $reason
): array {
            $r = $this->proposal($student, $year, $payment, $version, $accountVersion, $awardVersion, $input, $reason);
            $p = $r['proposal'];
            $actor = new EntityId($r['scope']['actor_id']);
            $operation = EntityId::generate();
            $this->audit->record($actor, 'pell_return_bank.reviewed', $payment);
            $after = $this->proposal(
                $student,
                $year,
                $payment,
                $version,
                $accountVersion,
                $awardVersion,
                $input,
                $reason
            );
            if (LedgerSchema::hash($p) !== LedgerSchema::hash($after['proposal'])) {
                throw new ConcurrentModificationException();
            }
            return ['proposal' => $p, 'operation_id' => $operation->value,
                'review_token' => $this->proof->issue(
                    'pell_return_bank',
                    $input['kind'],
                    $payment,
                    $actor,
                    $operation,
                    LedgerSchema::hash($p)
                )];
        });
    }

    private function verify(#[\SensitiveParameter] array $r, #[\SensitiveParameter] array $item): void
    {
        if (PellReturnBankRules::financial($item['action']['kind'])) {
            \Domain\Aid\Finance\AidSourceLedger::of($this->control)
                ->verifyReturnBankJournal($r['cash'], $item, $this->control);
        }
    }

    public function confirm(
        EntityId $student,
        int $year,
        EntityId $payment,
        int $version,
        ?int $accountVersion,
        ?int $awardVersion,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token
    ): array {
        return $this->confirmStep(
            false,
            $student,
            $year,
            $payment,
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
        EntityId $payment,
        int $version,
        ?int $accountVersion,
        ?int $awardVersion,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token
    ): array {
        return $this->confirmStep(
            true,
            $student,
            $year,
            $payment,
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
        EntityId $payment,
        int $version,
        ?int $accountVersion,
        ?int $awardVersion,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
        EntityId $operation,
        #[\SensitiveParameter] string $token
    ): array {
        return $this->transactions->run(function () use (
            $replay,
            $student,
            $year,
            $payment,
            $version,
            $accountVersion,
            $awardVersion,
            $input,
            $reason,
            $operation,
            $token
): array {
            $basis = $this->cash->paymentBasis($student, $year, $payment, false);
            $actor = new EntityId($basis['scope']['actor_id']);
            foreach ($basis['cash']['history'] as $item) {
                if ($item['operation_id'] !== $operation->value) {
                    continue;
                }
                if (
                    !in_array($item['action']['kind'], PellReturnBankRules::KINDS, true) ||
                    $item['version'] !== $version + 1 || $item['actor_id'] !== $actor->value ||
                    $item['reason'] !== $reason || $item['input_hash'] !== self::hashInput(
                        $student,
                        $year,
                        $payment,
                        $version,
                        $accountVersion,
                        $awardVersion,
                        $input
                    )
                ) {
                    throw new AccessDeniedException();
                }
                $p = ['action' => $item['action'], 'reason' => $reason,
                    'input_hash' => $item['input_hash'], 'basis_hash' => $item['basis_hash']];
                $this->proof->validate(
                    $token,
                    'pell_return_bank',
                    $item['action']['kind'],
                    $payment,
                    $actor,
                    $operation,
                    LedgerSchema::hash($p),
                    true
                );
                $this->verify($basis, $item);
                if (!$replay) {
                    $this->audit->record($actor, 'pell_return_bank.receipt_read', $payment);
                }
                if ($this->cash->paymentBasis($student, $year, $payment, false)['scope'] !== $basis['scope']) {
                    throw new ConcurrentModificationException();
                }
                return ['id' => $payment->value, 'version' => $item['version'], 'event_id' => $item['event_id']];
            }
            if ($replay) {
                throw new RecordNotFoundException();
            }
            $r = $this->proposal($student, $year, $payment, $version, $accountVersion, $awardVersion, $input, $reason);
            $p = $r['proposal'];
            $a = $p['action'];
            $financial = PellReturnBankRules::financial($a['kind']);
            $this->proof->validate(
                $token,
                'pell_return_bank',
                $a['kind'],
                $payment,
                $actor,
                $operation,
                LedgerSchema::hash($p)
            );
            $context = new EventContext($actor, $this->clock->now(), $operation, $operation, reason: $reason);
            $saved = $this->payments->record($payment, $version, $a, $p['basis_hash'], $p['input_hash'], $context);
            if ($financial) {
                $journal = Journal::post(
                    new JournalId($a['journal_id']),
                    PellReturnBankRules::journalReference($a),
                    new \DateTimeImmutable($a['posted_on']),
                    PellReturnBankRules::lines($a),
                    $actor,
                    PellReturnBankRules::accounting($a, $saved['event_id'])
                );
                $this->journals->save($journal, $context);
            }
            $this->audit->record($actor, 'pell_return_bank.recorded', $payment);
            $after = $this->cash->paymentBasis($student, $year, $payment, $financial);
            $this->verify($after, ['action' => $a, 'event_id' => $saved['event_id']]);
            $targets = [];
            foreach ($r['targets'] as $id => $target) {
                $targets[$id] = $this->control->records->account($id);
            }
            $accounting = $r['accounting'] ?? null;
            if ($financial) {
                $accounting['period_position']++;
            }
            if (
                $after['scope'] !== $r['scope'] || $after['cash']['version'] !== $version + 1 ||
                LedgerSchema::hash($after['cash']['state']) !== LedgerSchema::hash($r['after_state']) ||
                $after['account']->playhead() !== $r['account']->playhead() ||
                LedgerSchema::hash($after['account']->entries()) !== LedgerSchema::hash($r['account']->entries()) ||
                LedgerSchema::hash($after['parent']['definition']) !== LedgerSchema::hash($r['parent']['definition']) ||
                LedgerSchema::hash($after['accounting'] ?? null) !== LedgerSchema::hash($accounting) ||
                LedgerSchema::hash($targets) !== LedgerSchema::hash($r['targets'])
            ) {
                throw new ConcurrentModificationException();
            }
            if ($a['on'] > $this->today($after)) {
                throw new ConcurrentModificationException();
            }
            $this->proof->validate(
                $token,
                'pell_return_bank',
                $a['kind'],
                $payment,
                $actor,
                $operation,
                LedgerSchema::hash($p)
            );
            return $saved;
        });
    }
}
