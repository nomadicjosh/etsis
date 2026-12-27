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
                'refund', 'credit', 'waive', 'void_waiver' => false,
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
                    isset($this->bankReturns[$d['payment_id']])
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
    /** Completed refunds and account credits already taken from one receipt. */
    public function paymentAdjusted(string $payment): int
    {
        $total = 0;
        foreach ([...array_values($this->refunds), ...array_values($this->credits)] as $adjustment) {
            if ($adjustment['payment_id'] === $payment) {
                $total += $adjustment['minor'];
            }
        }
        return $total;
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
        return array_sum(array_column($this->payments, "minor")) -
        array_sum(array_column($this->refunds, "minor")) - array_sum(array_column($this->credits, 'minor'))
        - array_sum(array_column($this->bankReturns, 'minor'));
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
        + ($this->bankReturns === [] ? [] : ['bank_returns' => $this->bankReturns]);
    }
    public function receipt(string $operation): ?array
    {
        return $this->receipts[$operation] ?? null;
    }
}
