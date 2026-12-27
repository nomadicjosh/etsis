<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Service;

use Domain\ServiceFee\Event\ServiceFeeDecisionWasRecorded;
use Domain\ServiceFee\Repository\ServiceFeeRepository;
use Domain\ServiceFee\ServiceFee;
use Domain\ServiceFee\ValueObject\FeeSchema;
use Domain\ServiceFee\ValueObject\ServiceFeeId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\ValueObject\EntityId;

/** Internal source port. Caller owns authorization, the person lock and the shared transaction. */
final readonly class ServiceFeeLedger
{
    /** Staff decisions whose receipt shows the fee balance immediately afterwards. */
    private const array ADJUSTMENTS = [
        'payment', 'waive', 'void_waiver', 'refund', 'credit', 'void_payment', 'void_refund', 'void_credit',
    ];
    /** Decisions that draw on, restore or remove one recorded receipt. */
    private const array RECEIPT_ADJUSTMENTS = ['refund', 'credit', 'void_payment', 'void_refund', 'void_credit'];

    public function __construct(
        private ServiceFeeRepository $records,
        private HistoricalEventStore $history,
        private \Domain\Finance\Repository\LedgerControlRepository $controls,
        private ServiceFeePosting $posting,
    ) {
    }
    public static function stream(EntityId $fee): StreamReference
    {
        return new StreamReference(
            new ServiceFeeId($fee->value),
            "service_fee",
        );
    }
    public function load(
        EntityId $fee,
        ?HistoryReadBudget $budget = null,
    ): ServiceFee {
        return $this->replay($fee, $budget ?? new HistoryReadBudget());
    }

    private function replay(EntityId $fee, HistoryReadBudget $budget, ?\Closure $observe = null): ServiceFee
    {
        $root = ServiceFee::root(new ServiceFeeId($fee->value));
        $cursor = null;
        $through = null;
        do {
            $page = $budget->page($this->history, self::stream($fee), $cursor);
            $through ??= $page->throughVersion;
            if ($through !== $page->throughVersion) {
                throw new CorruptHistoryException();
            }
            foreach ($page->events as $stored) {
                $root->accept($stored);
                $observe?->__invoke($stored, $root);
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        $row = $this->records->find($fee);
        $s = $root->state();
        if (
            $root->playhead() !== $through ||
            ($row === null) !== ($through === 0) ||
            ($row !== null &&
                ($row["source_hash"] !== FeeSchema::hash($s) ||
                    (int) $row["version"] !== $through ||
                    $row["person_id"] !== $s["assessment"]["person_id"] ||
                    $row["owner_user_id"] !== $s["assessment"]["owner_id"] ||
                    $row["purpose"] !== $s["assessment"]["purpose"] ||
                    $row["target_hash"] !==
                        FeeSchema::hash($s["assessment"]["target"]) ||
                    $row["applied_to"] !== $s["applied_to"]))
        ) {
            throw new CorruptHistoryException();
        }
        return $root;
    }

    /**
     * The fee balance immediately after a payment, waiver, correction, refund, account credit or bank return,
     * before any later decisions.
     */
    private static function adjustmentBalance(ServiceFee $state): array
    {
        $facts = $state->state();
        $quote = $facts['assessment']['policy']['minor'];
        $basis = match (true) {
            $facts['waived'] => 'waived',
            $facts['applied_to'] !== null && empty($facts['bank_returns']) => 'applied',
            default => 'quote',
        };
        return [
            'quote_minor' => $quote,
            'basis' => $basis,
            'due_minor' => $basis === 'quote' ? $state->due() : 0,
            'excess_minor' => max(0, $facts['net_minor'] - $quote),
        ];
    }

    /** Return only the original staff decision, without reasons, payment instruments or provider data. */
    public function staffReceipt(EntityId $fee, EntityId $person, EntityId $operation, EntityId $actor): array
    {
        $receipt = null;
        $due = 0;
        $root = $this->replay(
            $fee,
            new HistoryReadBudget(),
            static function (StoredEvent $stored, ServiceFee $state) use ($operation, $actor, &$receipt, &$due): void {
                $payload = $stored->event->payload();
                if ($payload['operation_id'] === $operation->value) {
                    $details = $payload['details'];
                    $action = $payload['action'];
                    if (
                        $stored->context->actor?->value !== $actor->value
                        || !in_array($action, [...self::ADJUSTMENTS, 'reassess'], true)
                        || ($action === 'payment' && ($details['channel'] ?? null) !== 'staff')
                    ) {
                        throw new RecordNotFoundException();
                    }
                    if ($stored->operation?->value !== $operation->value) {
                        throw new CorruptHistoryException();
                    }
                    $receipt = [
                        'action' => $action,
                        'version' => $stored->event->playhead(),
                        'minor' => match ($action) {
                            'waive' => $due,
                            'reassess' => $details['policy']['minor'],
                            default => $details['minor'],
                        },
                        ...($action === 'reassess' ? [
                            'previous_policy' => $details['previous_policy'],
                            'policy' => $details['policy'],
                            'currency' => $details['policy']['currency'],
                        ] : []),
                        ...($action === 'void_waiver' ? ['waiver_id' => $details['waiver_id']] : []),
                        'payment_id' => in_array($action, self::RECEIPT_ADJUSTMENTS, true)
                            ? $details['payment_id'] : null,
                        ...(in_array($action, ['credit', 'void_credit'], true)
                            ? ['account_id' => $details['account_id']] : []),
                        ...(in_array($action, ['void_refund', 'void_credit'], true)
                            ? ['corrected_id' => $details[substr($action, 5) . '_id']] : []),
                        'net_minor' => $state->net(),
                        ...(in_array($action, self::ADJUSTMENTS, true)
                            ? ['balance_after' => self::adjustmentBalance($state)] : []),
                        'recorded_at' => $stored->recordedAt->format(DATE_ATOM),
                    ];
                }
                $due = $state->due();
            }
        );
        $assessment = $root->state()['assessment'];
        if ($receipt === null || $assessment['person_id'] !== $person->value) {
            throw new RecordNotFoundException();
        }
        $this->verifyReceipt($operation);
        return $receipt + [
            'fee_id' => $fee->value,
            'operation_id' => $operation->value,
            'currency' => $assessment['policy']['currency'],
        ];
    }

    public function verifyReceipt(EntityId $operation): void
    {
        if ($this->history->verifyOperation($operation) !== 1) {
            throw new CorruptHistoryException();
        }
    }

    /** @return array{ServiceFee, list<array<string, mixed>>} */
    public function decisions(
        EntityId $fee,
        int $before,
        bool $includeReasons,
        ?int $paymentVersion = null,
    ): array {
        $items = [];
        $payments = [];
        $waivers = [];
        $adjustments = [];
        $due = 0;
        $root = $this->replay(
            $fee,
            new HistoryReadBudget(),
            static function (
                StoredEvent $stored,
                ServiceFee $state
            ) use (
                &$items,
                &$payments,
                &$waivers,
                &$adjustments,
                &$due,
                $before,
                $includeReasons,
                $paymentVersion
            ): void {
                $version = $stored->event->playhead();
                if ($version >= $before) {
                    return;
                }
                $payload = $stored->event->payload();
                $details = $payload['details'];
                $action = $payload['action'];
                if ($action === 'payment') {
                    $payments[$details['payment_id']] = $version;
                } elseif ($action === 'waive') {
                    $waivers[$payload['operation_id']] = $version;
                } elseif (in_array($action, ['refund', 'credit'], true)) {
                    $adjustments[$payload['operation_id']] = $version;
                }
                $item = [
                    'version' => $version,
                    'action' => $action,
                    'recorded_at' => $stored->recordedAt->format(DATE_ATOM),
                    'reason' => $includeReasons ? $stored->context->reason : null,
                    'minor' => match ($action) {
                        'waive' => $due,
                        'payment', 'refund', 'credit', 'bank_return', 'void_waiver',
                        'void_payment', 'void_refund', 'void_credit' => $details['minor'],
                        default => null,
                    },
                    'net_minor' => $state->net(),
                    ...(in_array($action, [...self::ADJUSTMENTS, 'bank_return'], true)
                        ? [
                            'currency' => $state->state()['assessment']['policy']['currency'],
                            'balance_after' => self::adjustmentBalance($state),
                        ] : []),
                    ...($action === 'assess' ? ['policy' => $details['policy']] : []),
                    ...($action === 'reassess' ? [
                        'previous_policy' => $details['previous_policy'],
                        'policy' => $details['policy'],
                    ] : []),
                    'waiver_version' => $action === 'void_waiver'
                        ? $waivers[$details['waiver_id']] ?? throw new CorruptHistoryException()
                        : null,
                    'payment_version' => in_array($action, [...self::RECEIPT_ADJUSTMENTS, 'bank_return'], true)
                        ? $payments[$details['payment_id']] ?? throw new CorruptHistoryException()
                        : null,
                    // A correction names the version of the entry recorded in error.
                    ...(in_array($action, ['void_payment', 'void_refund', 'void_credit'], true) ? [
                        'corrects_version' => $action === 'void_payment'
                            ? $payments[$details['payment_id']]
                            : $adjustments[$details[substr($action, 5) . '_id']] ?? throw new CorruptHistoryException(),
                    ] : []),
                ];
                $due = $state->due();
                if (
                    $paymentVersion === null
                    || ($action === 'payment' && $version === $paymentVersion)
                    || $item['payment_version'] === $paymentVersion
                ) {
                    $items[] = $item;
                }
                if ($paymentVersion === null && count($items) > 21) {
                    array_shift($items);
                }
            }
        );
        return [$root, array_reverse($items)];
    }

    public function record(
        EntityId $fee,
        EntityId $operation,
        string $action,
        array $details,
        int $expected,
        EventContext $context,
        ?HistoryReadBudget $budget = null,
    ): ServiceFee {
        $this->controls->lock();
        $root = $this->load($fee, $budget);
        $details = $this->details($root, $action, $details);
        $intent = FeeSchema::hash([
            $fee->value,
            $action,
            $details,
            trim($context->reason ?? ""),
        ]);
        $old = $root->receipt($operation->value);
        if ($old !== null) {
            if (
                $old["intent"] !== $intent ||
                $old["actor"] !== $context->actor?->value
            ) {
                throw new ConcurrentModificationException(
                    "This fee operation has already been used.",
                );
            }
            return $root;
        }
        if ($root->playhead() !== $expected) {
            throw new ConcurrentModificationException(
                "This fee changed. Review it again.",
            );
        }
        $payload = [
            "operation_id" => $operation->value,
            "previous_id" => $root->state()["decision_id"],
            "action" => $action,
            "details" => $details,
            "intent" => $intent,
        ];
        $event = ServiceFeeDecisionWasRecorded::occur(
            new ServiceFeeId($fee->value),
            $payload,
            ["__aggregate_type" => "service_fee"],
        )->withPlayhead($expected + 1);
        $this->history->append(
            self::stream($fee),
            $operation,
            $expected,
            $context,
            [$event],
        );
        $stored =
        $this->history->latest(self::stream($fee)) ??
        throw new CorruptHistoryException();
        $before = $root->state();
        $root->accept($stored);
        $this->posting->advance($before, $root, $stored, $context);
        $this->records->save($root, $expected);
        return $root;
    }

    /** Whether account credit from this fee can be placed in the ledger for its currency. */
    public function creditReady(ServiceFee $root): bool
    {
        return $this->posting->creditReady($root);
    }

    /** The fee's latest protected decision, read in the caller's transaction. */
    public function latest(EntityId $fee): StoredEvent
    {
        return $this->history->latest(self::stream($fee)) ?? throw new CorruptHistoryException();
    }

    public function details(ServiceFee $root, string $action, array $details): array
    {
        return $this->posting->details($root, $action, $details);
    }
}
