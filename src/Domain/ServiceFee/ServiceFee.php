<?php

declare(strict_types=1);

namespace Domain\ServiceFee;

use Codefy\Domain\Aggregate\EventSourcedAggregate;
use Domain\ServiceFee\Event\ServiceFeeDecisionWasRecorded;
use Domain\ServiceFee\ValueObject\FeeSchema;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\StoredEvent;

/** A prospect/student service charge and its actual receipts; never a student-account substitute. */
final class ServiceFee extends EventSourcedAggregate
{
    public const array FIELDS = FeeSchema::FIELDS;
    private ?array $assessment = null;
    private ?string $previous = null;
    private array $payments = [];
    private array $refunds = [];
    /** @var array<string, array<string, mixed>> Paid money moved to the student account, by decision. */
    private array $credits = [];
    private array $paymentVersions = [];
    private array $bankReturns = [];
    /**
     * Staff-recorded payments, completed refunds and account credits later corrected as recorded in error,
     * by kind and entry, naming the correcting decision. The original entries stay recorded.
     *
     * @var array{payment: array<string, string>, refund: array<string, string>, credit: array<string, string>}
     */
    private array $corrected = ['payment' => [], 'refund' => [], 'credit' => []];
    private ?string $waiverId = null;
    private ?string $applied = null;
    private ?array $appliedReference = null;
    private array $receipts = [];
    private array $captureStates = [];
    private bool $reassessmentBlocked = false;
    private bool $correctedWaiver = false;
    private bool $reassessed = false;

    public static function validate(array $p): void
    {
        FeeSchema::validate($p);
    }
    public function accept(StoredEvent $stored): void
    {
        $e = $stored->event;
        self::validate($p = $e->payload());
        if (
            !($e instanceof ServiceFeeDecisionWasRecorded) ||
            !$e->aggregateId()->equals($this->aggregateId()) ||
            $e->playhead() !== $this->playhead() + 1 ||
            $stored->context->origin !== "command" ||
            $stored->context->actor === null ||
            $stored->context->reason === null ||
            $stored->context->effectiveAt === null ||
            $stored->context->correlation?->value !== $p["operation_id"] ||
            $stored->context->causation?->value !== $this->previous ||
            $p["previous_id"] !== $this->previous ||
            isset($this->receipts[$p["operation_id"]]) ||
            $this->playhead() >= 200
        ) {
            throw new CorruptHistoryException();
        }
        $intent = FeeSchema::hash([
            (string) $this->aggregateId(),
            $p["action"],
            $p["details"],
            trim($stored->context->reason),
        ]);
        if (!hash_equals($p["intent"], $intent)) {
            throw new CorruptHistoryException();
        }
        $this->applyThat($e);
        $this->playhead = $e->playhead();
        $this->receipts[$p["operation_id"]] = [
            "intent" => $intent,
            "actor" => $stored->context->actor->value,
        ];
    }
    public function whenServiceFeeDecisionWasRecorded(
        ServiceFeeDecisionWasRecorded $e,
    ): void {
        $p = $e->payload();
        $d = $p["details"];
        if ($p["action"] === "assess") {
            if ($this->assessment !== null) {
                throw new CorruptHistoryException();
            }
            $this->assessment = $d;
        } elseif ($p['action'] === 'reassess') {
            if (
                !$this->canReassess($d['policy']['currency'])
                || FeeSchema::hash($this->assessment['policy']) !== FeeSchema::hash($d['previous_policy'])
                || $d['policy']['revision'] <= $this->assessment['policy']['revision']
                || ($this->payments !== []
                    && FeeSchema::hash($d['accounting']) !== FeeSchema::hash($this->assessment['accounting'] ?? null))
            ) {
                throw new CorruptHistoryException();
            }
            $this->reassessed = true;
            $this->assessment['policy'] = $d['policy'];
            $this->assessment['accounting'] = $d['accounting'];
        } else {
            $this->reassessmentBlocked = $this->reassessmentBlocked || match ($p['action']) {
                'payment' => $d['channel'] !== 'staff',
                'refund', 'credit', 'waive', 'void_waiver', 'void_payment', 'void_refund', 'void_credit' => false,
                default => true,
            };
            if ($this->assessment === null) {
                throw new CorruptHistoryException();
            }
            if ($this->pendingReturn() && !in_array($p['action'], ['capture_progress', 'bank_return'], true)) {
                throw new \Domain\Payments\Exception\CapturePendingException();
            }
            if ($p['action'] === 'capture_reserve') {
                $this->captureStates = \Domain\Payments\ValueObject\CaptureState::reserve(
                    $this->captureStates,
                    $d,
                    $this->due(),
                    $this->assessment['policy']['currency']
                );
            } elseif ($p['action'] === 'capture_progress') {
                $this->captureStates = \Domain\Payments\ValueObject\CaptureState::advance($this->captureStates, $d);
            } elseif ($p["action"] === "payment") {
                if (($this->assessment['accounting'] ?? null) !== null && !isset($d['asset'])) {
                    throw new CorruptHistoryException();
                }
                if (
                    isset($this->payments[$d["payment_id"]]) ||
                    $d["currency"] !==
                        $this->assessment["policy"]["currency"] ||
                    array_sum(array_column($this->payments, "minor")) >
                        2000000000 - $d["minor"]
                ) {
                    throw new CorruptHistoryException();
                }
                if (isset($this->captureStates[$d['payment_id']]) && $d['channel'] !== 'provider') {
                    throw new CorruptHistoryException();
                }
                if (isset($this->captureStates[$d['payment_id']]) && $d['channel'] === 'provider') {
                    $capture = $this->captureStates[$d['payment_id']];
                    $method = ($capture['plan']['collection'] ?? null) === 'ach' ? 'bank_transfer' : 'card';
                    if (
                        $capture['state'] !== 'received' || $d['minor'] !== $capture['received_minor']
                        || $d['session'] !== $capture['plan']['session']
                        || $d['method'] !== $method
                    ) {
                        throw new CorruptHistoryException();
                    }
                    $this->captureStates = \Domain\Payments\ValueObject\CaptureState::advance(
                        $this->captureStates,
                        ['payment_id' => $d['payment_id'], 'state' => 'paid', 'received_minor' => $d['minor']]
                    );
                }
                if (($this->assessment['accounting'] ?? null) !== null) {
                    $asset = $d['channel'] === 'provider'
                    ? $this->captureStates[$d['payment_id']]['plan']['receipt']['asset']
                    : $this->assessment['accounting']['definition']['cash'];
                    if ($d['asset'] !== array_intersect_key($asset, array_flip(['id', 'code', 'title']))) {
                        throw new CorruptHistoryException();
                    }
                }
                $this->payments[$d["payment_id"]] = $d;
                $this->paymentVersions[$d["payment_id"]] = $e->playhead();
            } elseif ($p["action"] === "waive") {
                if (
                    !$this->assessment["policy"]["waivers"] ||
                    $this->cleared() ||
                    $this->applied !== null
                ) {
                    throw new CorruptHistoryException();
                }
                $this->waiverId = $p['operation_id'];
            } elseif ($p['action'] === 'void_waiver') {
                if (
                    $this->correctableWaiver() !== $d['waiver_id']
                    || $d['minor'] !== $this->assessment['policy']['minor'] - $this->net()
                ) {
                    throw new CorruptHistoryException();
                }
                $this->waiverId = null;
                $this->correctedWaiver = true;
            } elseif ($p["action"] === "apply") {
                if (!$this->cleared() || $this->applied !== null) {
                    throw new CorruptHistoryException();
                }
                $this->applied = $d["target_id"];
                $this->appliedReference = [
                    "fee_id" => (string) $this->aggregateId(),
                    "decision_id" => $p["operation_id"],
                    "minor" => $this->assessment["policy"]["minor"],
                    "currency" => $this->assessment["policy"]["currency"],
                    "waived" => $this->waiverId !== null,
                    "version" => $e->playhead(),
                ];
            } elseif (in_array($p['action'], ['void_payment', 'void_refund', 'void_credit'], true)) {
                $this->correct($p['action'], $d, $p['operation_id']);
            } elseif ($p['action'] === 'bank_return') {
                $capture = $this->captureStates[$d['payment_id']] ?? throw new CorruptHistoryException();
                $payment = $this->payments[$d['payment_id']] ?? throw new CorruptHistoryException();
                if (
                    isset($this->bankReturns[$d['payment_id']]) || ($capture['plan']['collection'] ?? null) !== 'ach'
                    || $capture['state'] !== 'return_pending' || $capture['received_minor'] !== $d['minor']
                    || $capture['plan']['session'] !== $d['session'] || $capture['intent'] !== $d['intent']
                    || $payment['minor'] !== $d['minor'] || $payment['channel'] !== 'provider'
                    || $payment['session'] !== $d['session']
                ) {
                    throw new CorruptHistoryException();
                }
                $this->bankReturns[$d['payment_id']] = $d;
                $this->captureStates = \Domain\Payments\ValueObject\CaptureState::advance(
                    $this->captureStates,
                    ['payment_id' => $d['payment_id'], 'state' => 'returned',
                    'received_minor' => $d['minor'],
                    'intent' => $d['intent']]
                );
            } else {
                $payment =
                $this->payments[$d["payment_id"]] ??
                throw new CorruptHistoryException();
                // Completed refunds and account credits share the original receipt's remaining amount.
                if (
                    isset($this->bankReturns[$d['payment_id']]) || isset($this->corrected['payment'][$d['payment_id']])
                    || $this->paymentAdjusted($d['payment_id']) > $payment["minor"] - $d["minor"]
                ) {
                    throw new CorruptHistoryException();
                }
                if ($p['action'] === 'credit') {
                    if ($d['currency'] !== $this->assessment['policy']['currency']) {
                        throw new CorruptHistoryException();
                    }
                    $this->credits[$p["operation_id"]] = $d;
                } else {
                    $this->refunds[$p["operation_id"]] = $d;
                }
            }
        }
        $this->assertCaptureBudget();
        $this->previous = $p["operation_id"];
    }
    /** Completed refunds and account credits already taken from one receipt, excluding corrected ones. */
    public function paymentAdjusted(string $payment): int
    {
        $total = 0;
        foreach (['refund' => $this->refunds, 'credit' => $this->credits] as $kind => $adjustments) {
            foreach ($adjustments as $id => $adjustment) {
                if ($adjustment['payment_id'] === $payment && !isset($this->corrected[$kind][$id])) {
                    $total += $adjustment['minor'];
                }
            }
        }
        return $total;
    }

    /**
     * Records that a staff entry was recorded in error. Only an uncorrected entry with exactly its recorded
     * amount can be corrected; a payment only once nothing still draws on it, and never one a provider captured.
     */
    private function correct(string $action, array $d, string $operation): void
    {
        $kind = substr($action, 5);
        if ($kind === 'payment') {
            $payment = $this->payments[$d['payment_id']] ?? throw new CorruptHistoryException();
            if (
                $payment['channel'] !== 'staff' || $payment['minor'] !== $d['minor']
                || isset($this->corrected['payment'][$d['payment_id']])
                || isset($this->bankReturns[$d['payment_id']])
                || $this->paymentAdjusted($d['payment_id']) !== 0
            ) {
                throw new CorruptHistoryException();
            }
            $this->corrected['payment'][$d['payment_id']] = $operation;
            return;
        }
        $id = $d[$kind . '_id'];
        $entry = ($kind === 'refund' ? $this->refunds : $this->credits)[$id] ?? throw new CorruptHistoryException();
        $recorded = $kind === 'refund'
        ? ['payment_id' => $entry['payment_id'], 'minor' => $entry['minor']]
        : $entry;
        $claimed = $d;
        unset($claimed[$kind . '_id']);
        if (
            FeeSchema::hash($recorded) !== FeeSchema::hash($claimed)
            || isset($this->corrected[$kind][$id])
            || isset($this->corrected['payment'][$entry['payment_id']])
            || isset($this->bankReturns[$entry['payment_id']])
        ) {
            throw new CorruptHistoryException();
        }
        $this->corrected[$kind][$id] = $operation;
    }

    /**
     * Entries staff could correct as recorded in error now: staff payments nothing draws on, and uncorrected
     * completed refunds and account credits on receipts without a bank return.
     *
     * @return list<array{action:string,id:string,payment_id:string,minor:int}>
     */
    public function correctable(): array
    {
        if ($this->assessment === null || $this->pendingReturn()) {
            return [];
        }
        $items = [];
        foreach ($this->payments as $id => $payment) {
            if (
                $payment['channel'] === 'staff' && !isset($this->corrected['payment'][$id])
                && !isset($this->bankReturns[$id]) && $this->paymentAdjusted($id) === 0
            ) {
                $items[] = ['action' => 'void_payment', 'id' => $id, 'payment_id' => $id, 'minor' => $payment['minor']];
            }
        }
        foreach (['refund' => $this->refunds, 'credit' => $this->credits] as $kind => $entries) {
            foreach ($entries as $id => $entry) {
                if (
                    !isset($this->corrected[$kind][$id]) && !isset($this->corrected['payment'][$entry['payment_id']])
                    && !isset($this->bankReturns[$entry['payment_id']])
                ) {
                    $items[] = ['action' => 'void_' . $kind, 'id' => $id, 'payment_id' => $entry['payment_id'],
                        'minor' => $entry['minor']];
                }
            }
        }
        return $items;
    }

    /** The correcting decision for a payment, refund or credit recorded in error, if any. */
    public function correction(string $kind, string $id): ?string
    {
        return $this->corrected[$kind][$id] ?? null;
    }

    public function paymentVersion(string $payment): ?int
    {
        return $this->paymentVersions[$payment] ?? null;
    }

    public function captures(): array
    {
        return $this->captureStates;
    }

    public function correctableWaiver(): ?string
    {
        if (
            $this->waiverId === null || $this->applied !== null || $this->pendingReturn()
            || $this->net() < 0 || $this->net() >= $this->assessment['policy']['minor']
            || \Domain\Payments\ValueObject\CaptureState::held($this->captureStates) !== 0
        ) {
            return null;
        }
        return $this->waiverId;
    }

    public function reassessed(): bool
    {
        return $this->reassessed;
    }

    public function canReassess(string $currency): bool
    {
        return $this->assessment !== null && !$this->reassessmentBlocked && $this->waiverId === null
        && (($this->payments === [] && !$this->correctedWaiver) || $this->assessment['policy']['currency'] === $currency);
    }

    public function due(): int
    {
        return $this->assessment === null || $this->waiverId !== null
        ? 0 : max(0, $this->assessment['policy']['minor'] - $this->net());
    }

    public function assertCaptureBudget(): void
    {
        \Domain\Payments\ValueObject\CaptureState::assertBudget($this->captureStates, $this->due());
    }

    public function pendingReturn(): bool
    {
        return array_any(
            $this->captureStates,
            static fn (array $capture): bool => in_array($capture['state'], ['return_pending', 'return_review'], true)
        );
    }

    public function cleared(): bool
    {
        return $this->assessment !== null && !$this->pendingReturn() &&
        ($this->waiverId !== null ||
        $this->net() >= $this->assessment["policy"]["minor"]);
    }
    public function net(): int
    {
        $active = fn (array $entries, string $kind): int => array_sum(array_column(
            array_diff_key($entries, $this->corrected[$kind]),
            'minor',
        ));
        return $active($this->payments, 'payment') - $active($this->refunds, 'refund')
        - $active($this->credits, 'credit') - array_sum(array_column($this->bankReturns, 'minor'));
    }
    public function state(): array
    {
        return [
            "assessment" => $this->assessment,
            "decision_id" => $this->previous,
            "payments" => $this->payments,
            "refunds" => $this->refunds,
            "waived" => $this->waiverId !== null,
            "applied_to" => $this->applied,
            "applied_reference" => $this->appliedReference,
            "cleared" => $this->cleared(),
            "net_minor" => $this->net(),
            "version" => $this->playhead(),
        ] + ($this->captureStates === [] ? [] : ['captures' => $this->captureStates])
        + ($this->credits === [] ? [] : ['credits' => $this->credits])
        + ($this->bankReturns === [] ? [] : ['bank_returns' => $this->bankReturns])
        + (array_filter($this->corrected) === [] ? [] : ['corrected' => array_filter($this->corrected)]);
    }
    public function receipt(string $operation): ?array
    {
        return $this->receipts[$operation] ?? null;
    }
}
