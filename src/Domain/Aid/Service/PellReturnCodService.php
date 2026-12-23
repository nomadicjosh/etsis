<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Access\Repository\AccessRepository;
use Domain\Aid\ValueObject\PellCashPaymentRules;
use Domain\Aid\ValueObject\PellReturnBankRules;
use Domain\Aid\ValueObject\PellReturnCodRules;
use Domain\Aid\ValueObject\SapRules;
use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** Reconciles genuine local reductions with actual accepted files, without another money movement. */
final readonly class PellReturnCodService
{
    public function __construct(
        private PellRecipientCashService $cash,
        private PellCashPaymentLedger $payments,
        private PellFederalFence $fence,
        private PellDisbursementSources $financial,
        private AccessRepository $roles,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private ReviewProof $proof
    ) {
    }

    private function basic(EntityId $student, int $year, EntityId $payment): array
    {
        $r = $this->cash->paymentBasis($student, $year, $payment, false);
        foreach (
            [FederalExchangeService::READ, FederalExchangeService::SUBMIT,
            FederalExchangeService::RESOLVE] as $duty
        ) {
            if (
                $this->access->requirePermission($duty)->value !== $r['scope']['actor_id'] ||
                !$this->roles->allows($r['scope']['actor_id'], $duty)
            ) {
                throw new AccessDeniedException();
            }
        }
        return $r;
    }

    private function capture(EntityId $student, int $year, EntityId $payment): array
    {
        $r = $this->basic($student, $year, $payment);
        return $r + ['peers' => $this->fence->inspect($r['parent']),
            'inventory' => $this->financial->capture($r['parent']), 'roots' => $this->payments->forAward($r['parent'])];
    }

    private function today(#[\SensitiveParameter] array $r): string
    {
        return $this->clock->now()->setTimezone(new \DateTimeZone(
            PellCashPaymentRules::issueTimezone($r['cash']['state']['payment'])
        ))->format('Y-m-d');
    }

    private static function parentPosition(#[\SensitiveParameter] array $r): array
    {
        $p = $r['parent'];
        $last = $p['history'][count($p['history']) - 1];
        return ['id' => $p['id'], 'version' => $p['version'], 'event_id' => $last['event_id'],
            'source_hash' => LedgerSchema::hash($p['definition'])];
    }

    private static function otherCashHash(#[\SensitiveParameter] array $r): string
    {
        return LedgerSchema::hash(array_map(PellFederalReportChain::position(...), array_values(array_filter(
            $r['roots'],
            static fn(array $root): bool => $root['id'] !== $r['cash']['id']
        ))));
    }

    private static function sourceHash(#[\SensitiveParameter] array $r): string
    {
        return LedgerSchema::hash([$r['scope'], self::parentPosition($r), $r['account']->playhead(),
            $r['account']->entries(), $r['inventory'], array_map(PellFederalReportChain::position(...), $r['peers']),
            self::otherCashHash($r)]);
    }

    private static function snapshotHash(#[\SensitiveParameter] array $r): string
    {
        return LedgerSchema::hash([self::sourceHash($r), $r['cash']]);
    }

    private static function publicGroup(#[\SensitiveParameter] array $g): array
    {
        return array_diff_key($g, ['report' => true]) + ['file_version' => $g['report']['version']];
    }

    public function context(EntityId $student, int $year, EntityId $payment, EntityId $return): array
    {
        return $this->transactions->run(function () use ($student, $year, $payment, $return): array {
            $r = $this->capture($student, $year, $payment);
            $original = PellReturnCodSources::original($r['cash'], $return->value);
            $choices = [];
            foreach (PellFederalReportChain::nodes($r['peers']) as $file) {
                try {
                    $choices[] = self::publicGroup(PellReturnCodSources::verifiedGroup(
                        $file,
                        $original,
                        $r['peers'],
                        $r['inventory']['items']
                    ));
                } catch (\InvalidArgumentException | ConcurrentModificationException) {
                    continue;
                }
            }
            $this->audit->record(new EntityId($r['scope']['actor_id']), 'pell_return_cod.context_read', $payment);
            if (self::snapshotHash($r) !== self::snapshotHash($this->capture($student, $year, $payment))) {
                throw new ConcurrentModificationException();
            }
            $bank = PellReturnBankRules::summary(PellReturnBankRules::timeline($r['cash']['state'])[$return->value]);
            return ['payment_id' => $payment->value, 'return_id' => $return->value,
                'version' => $r['cash']['version'], 'account_version' => $r['account']->playhead(),
                'award_version' => $r['parent']['version'], 'on' => $this->today($r),
                'timezone' => PellCashPaymentRules::issueTimezone($r['cash']['state']['payment']),
                'original_on' => $original['action']['on'],
                    'original_amount_minor' => $original['action']['amount_minor'],
                'return_due_on' => $original['action']['return_due_on'],
                'credits' => array_map(static fn(array $a): array => array_intersect_key(
                    $a,
                    array_flip(['id', 'amount_minor'])
                ), $original['action']['credit_allocations']),
                'choices' => $choices, 'bank' => array_diff_key($bank, ['attempts' => true]),
                'current' => PellReturnCodSources::current(
                    $r['cash'],
                    $return->value,
                    $r['peers'],
                    $r['inventory']['items']
                )];
        });
    }

    private static function inputHash(
        EntityId $student,
        int $year,
        EntityId $payment,
        int $version,
        int $accountVersion,
        int $awardVersion,
        #[\SensitiveParameter] array $input
    ): string {
        return LedgerSchema::hash([$student->value, $year, $payment->value, $version, $accountVersion,
            $awardVersion, $input]);
    }

    private function proposal(
        #[\SensitiveParameter] array $r,
        int $version,
        int $accountVersion,
        int $awardVersion,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason
    ): array {
        PellReturnCodRules::input($input);
        SapRules::text($reason, 1000, multiline: true);
        if (
            $version !== $r['cash']['version'] || $accountVersion !== $r['account']->playhead() ||
            $awardVersion !== $r['parent']['version'] || $version >= 32
        ) {
            throw new ConcurrentModificationException();
        }
        if (
            PellReturnCodSources::current(
                $r['cash'],
                $input['return_id'],
                $r['peers'],
                $r['inventory']['items']
            ) === true
        ) {
            throw new \InvalidArgumentException(trans('This original program return already has current COD ' .
                'reconciliation.'));
        }
        $selected = PellReturnCodSources::selection(
            $r['cash'],
            $input['return_id'],
            $input['report_ids'],
            $r['peers'],
            $r['inventory']['items']
        );
        $action = ['kind' => 'reconcile_cod', 'payment_id' => $r['cash']['id'], 'return_id' => $input['return_id'],
            'on' => $this->today($r), 'reference' => $input['reference'], 'qualifications' => $input['qualifications'],
            ...$selected, 'basis' => ['parent' => self::parentPosition($r),
                'payment' => PellFederalReportChain::position($r['cash']),
                    'financial_hash' => $r['inventory']['basis_hash'],
                'peer_hash' => LedgerSchema::hash(array_map(PellFederalReportChain::position(...), $r['peers'])),
                'other_cash_hash' => self::otherCashHash($r)]];
        PellReturnCodRules::apply($r['cash']['state'], $action);
        $p = $r['cash']['state']['payment'];
        return ['action' => $action, 'reason' => $reason, 'basis_hash' => self::snapshotHash($r),
            'input_hash' => self::inputHash(
                new EntityId($p['student_id']),
                $p['year'],
                new EntityId($r['cash']['id']),
                $version,
                $accountVersion,
                $awardVersion,
                $input
            )];
    }

    public function review(
        EntityId $student,
        int $year,
        EntityId $payment,
        int $version,
        int $accountVersion,
        int $awardVersion,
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
            $r = $this->capture($student, $year, $payment);
            $p = $this->proposal($r, $version, $accountVersion, $awardVersion, $input, $reason);
            $actor = new EntityId($r['scope']['actor_id']);
            $this->audit->record($actor, 'pell_return_cod.reviewed', $payment);
            $after = $this->capture($student, $year, $payment);
            if (
                LedgerSchema::hash($p) !== LedgerSchema::hash($this->proposal(
                    $after,
                    $version,
                    $accountVersion,
                    $awardVersion,
                    $input,
                    $reason
                ))
            ) {
                throw new ConcurrentModificationException();
            }
            $operation = EntityId::generate();
            $a = $p['action'];
            return ['proposal' => ['payment_id' => $payment->value, 'return_id' => $a['return_id'],
                'on' => $a['on'], 'reference' => $a['reference'], 'qualifications' => $a['qualifications'],
                'timezone' => PellCashPaymentRules::issueTimezone($r['cash']['state']['payment']),
                'groups' => array_map(self::publicGroup(...), $a['groups']), 'reason' => $reason],
                'operation_id' => $operation->value, 'review_token' => $this->proof->issue(
                    'pell_return_cod',
                    'reconcile_cod',
                    $payment,
                    $actor,
                    $operation,
                    LedgerSchema::hash($p)
                )];
        });
    }

    public function confirm(
        EntityId $student,
        int $year,
        EntityId $payment,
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
            $payment,
            $version,
            $accountVersion,
            $awardVersion,
            $input,
            $reason,
            $operation,
            $token
): array {
            $basic = $this->basic($student, $year, $payment);
            $actor = new EntityId($basic['scope']['actor_id']);
            foreach ($basic['cash']['history'] as $item) {
                if ($item['operation_id'] !== $operation->value) {
                    continue;
                }
                if (
                    $item['action']['kind'] !== 'reconcile_cod' || $item['version'] !== $version + 1 ||
                    $item['actor_id'] !== $actor->value || $item['reason'] !== $reason ||
                    $item['input_hash'] !== self::inputHash(
                        $student,
                        $year,
                        $payment,
                        $version,
                        $accountVersion,
                        $awardVersion,
                        $input
                    )
                ) {
                    throw new ConcurrentModificationException();
                }
                $p = ['action' => $item['action'], 'reason' => $reason, 'basis_hash' => $item['basis_hash'],
                    'input_hash' => $item['input_hash']];
                $this->proof->validate(
                    $token,
                    'pell_return_cod',
                    'reconcile_cod',
                    $payment,
                    $actor,
                    $operation,
                    LedgerSchema::hash($p),
                    true
                );
                if (!$replay) {
                    $this->audit->record($actor, 'pell_return_cod.receipt_read', $payment);
                }
                if ($basic['scope'] !== $this->basic($student, $year, $payment)['scope']) {
                    throw new ConcurrentModificationException();
                }
                return ['id' => $payment->value, 'version' => $item['version'], 'event_id' => $item['event_id']];
            }
            if ($replay) {
                throw new RecordNotFoundException();
            }
            $r = $this->capture($student, $year, $payment);
            $p = $this->proposal($r, $version, $accountVersion, $awardVersion, $input, $reason);
            $this->proof->validate(
                $token,
                'pell_return_cod',
                'reconcile_cod',
                $payment,
                $actor,
                $operation,
                LedgerSchema::hash($p)
            );
            $saved = $this->payments->record(
                $payment,
                $version,
                $p['action'],
                $p['basis_hash'],
                $p['input_hash'],
                new EventContext($actor, $this->clock->now(), $operation, $operation, reason: $reason)
            );
            $this->audit->record($actor, 'pell_return_cod.recorded', $payment);
            $after = $this->capture($student, $year, $payment);
            if (
                $after['cash']['version'] !== $saved['version'] ||
                LedgerSchema::hash($after['cash']['state']) !==
                    LedgerSchema::hash(PellReturnCodRules::apply($r['cash']['state'], $p['action'])) ||
                self::sourceHash($r) !== self::sourceHash($after) || $p['action']['on'] !== $this->today($after)
            ) {
                throw new ConcurrentModificationException();
            }
            $this->proof->validate(
                $token,
                'pell_return_cod',
                'reconcile_cod',
                $payment,
                $actor,
                $operation,
                LedgerSchema::hash($p)
            );
            return $saved;
        });
    }
}
