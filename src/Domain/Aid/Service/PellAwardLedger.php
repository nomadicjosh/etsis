<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Aid\Event\PellAwardWasRecorded;
use Domain\Aid\Repository\PellAwardRepository;
use Domain\Aid\ValueObject\PellAwardId;
use Domain\Aid\ValueObject\PellAwardRules;
use Domain\Aid\ValueObject\PellCreditAuthorization;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\ValueObject\DerivedIdentity;
use Domain\Shared\ValueObject\EntityId;

final readonly class PellAwardLedger
{
    public function __construct(
        public PellAwardRepository $records,
        private HistoricalEventStore $history,
    ) {
    }

    public static function id(EntityId $student, int $year): EntityId
    {
        return DerivedIdentity::from($student, "sis.pell_award:" . $year);
    }

    public static function position(#[\SensitiveParameter] array $r): array
    {
        $last = $r['history'][count($r['history']) - 1];
        return ['id' => $r['id'], 'version' => $r['version'], 'event_id' => $last['event_id'],
            'source_hash' => LedgerSchema::hash($r['definition'])];
    }

    private function stream(EntityId $id): StreamReference
    {
        return new StreamReference(new PellAwardId($id->value), "pell_award");
    }

    public function load(
        EntityId $id,
        ?HistoryReadBudget $budget = null,
    ): ?array {
        $row = $this->records->find($id);
        $budget ??= new HistoryReadBudget(
            maximumEvents: 64,
            maximumBytes: 2097152,
            maximumMilliseconds: 2000,
        );
        $cursor = null;
        $items = [];
        $before = null;
        $bytes = 0;
        do {
            $page = $budget->page($this->history, $this->stream($id), $cursor);
            foreach ($page->events as $stored) {
                $event = $stored->event;
                $payload = $event->payload();
                $context = $stored->context;
                $bytes += strlen(json_encode([$event->payload(), $event->metadata()], JSON_THROW_ON_ERROR));
                if (
                    !($event instanceof PellAwardWasRecorded) ||
                    count($items) >= 64 ||
                    (string) $event->aggregateId() !== $id->value ||
                    $event->playhead() !== count($items) + 1 ||
                    $context->actor === null ||
                    $context->reason === null ||
                    $context->origin !== "command" ||
                    $context->correlation?->value !==
                        $payload["operation_id"] ||
                    $payload["intent"] !==
                        LedgerSchema::hash([
                            $payload['definition'],
                            $payload['kind'],
                            $context->reason,
                            $payload["basis_hash"],
                            $payload["input_hash"],
                        ])
                ) {
                    throw new CorruptHistoryException();
                }
                PellAwardRules::transition($before, $payload["definition"], $payload["kind"]);
                if ($payload['kind'] === 'disburse') {
                    $action = $payload['definition']['financial_actions'][
                    count($payload['definition']['financial_actions']) - 1
                    ];
                    if (
                        !PellCreditAuthorization::matches($action, ['id' => $id->value,
                        'version' => count($items), 'definition' => $before, 'history' => $items])
                    ) {
                        throw new CorruptHistoryException();
                    }
                }
                if (in_array($payload['kind'], ['revise_paid', 'allocate_paid'], true)) {
                    $revision = $payload['definition'][$payload['kind'] === 'revise_paid'
                    ? 'paid_revision' : 'paid_allocation'];
                    if (
                        $revision['id'] !== $payload['operation_id'] ||
                        LedgerSchema::hash($revision['basis']['award']) !== LedgerSchema::hash(self::position([
                            'id' => $id->value, 'version' => count($items), 'history' => $items, 'definition' => $before
                        ]))
                    ) {
                        throw new CorruptHistoryException();
                    }
                }
                $before = $payload["definition"];
                if (
                    (!in_array($payload['kind'], ['link_exchange', 'disburse', 'link_cash'], true) &&
                        $before['action_on'] !== $context->effectiveAt->format('Y-m-d')) ||
                    $before['action_on'] > $context->effectiveAt->format('Y-m-d') ||
                    $id->value !==
                        self::id(
                            new EntityId($before["student_id"]),
                            $before["year"],
                        )->value
                ) {
                    throw new CorruptHistoryException();
                }
                if ($payload['kind'] === 'disburse') {
                    $action = $before['financial_actions'][count($before['financial_actions']) - 1];
                    if (
                        $action['id'] !== $payload['operation_id'] ||
                        $action['posted_on'] !== $context->effectiveAt
                            ->setTimezone(new \DateTimeZone($action['accounting']['timezone']))->format('Y-m-d') ||
                        ($action['notice']['sent_at'] !== null &&
                            new \DateTimeImmutable($action['notice']['sent_at']) > $context->effectiveAt)
                    ) {
                        throw new CorruptHistoryException();
                    }
                }
                $items[] = [
                    "version" => $event->playhead(),
                    "event_id" => (string) $event->eventId(),
                    'definition' => $before,
                    'kind' => $payload['kind'],
                    "actor_id" => $context->actor->value,
                    "reason" => $context->reason,
                    "operation_id" => $payload["operation_id"],
                    'causation_id' => $context->causation?->value,
                    'effective_at' => $context->effectiveAt->format('Y-m-d\TH:i:s.uP'),
                    "basis_hash" => $payload["basis_hash"],
                    "input_hash" => $payload["input_hash"],
                    "recorded_at" => $stored->recordedAt->format(DATE_ATOM),
                ];
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        if ($row === null && $items === []) {
            return null;
        }
        if ($row === null || $items === []) {
            throw new CorruptHistoryException();
        }
        $last = $items[count($items) - 1];
        foreach (
            self::header($before, $last["version"], $last["event_id"]) as $key => $expected
        ) {
            $actual = in_array($key, ["version", "year"], true)
            ? (int) $row[$key]
            : $row[$key];
            if ($actual !== $expected) {
                throw new CorruptHistoryException();
            }
        }
        return [
            "id" => $id->value,
            "version" => $last["version"],
            "definition" => $before,
            "history" => $items,
            'stream_bytes' => $bytes,
        ];
    }

    private static function header(
        array $definition,
        int $version,
        string $event,
    ): array {
        return [
            "version" => $version,
            "event_id" => $event,
            "source_hash" => LedgerSchema::hash($definition),
            "student_id" => $definition["student_id"],
            "year" => $definition["year"],
            "status" => $definition["cancelled"] ? "cancelled" : "authorized",
        ];
    }

    public function record(
        EntityId $id,
        #[\SensitiveParameter] array $definition,
        string $kind,
        int $version,
        string $basis,
        string $inputHash,
        #[\SensitiveParameter] EventContext $context,
    ): array {
        $before = $this->load($id);
        if ($version < 0 || $version >= 64 || ($before['version'] ?? 0) !== $version) {
            throw new \Domain\Shared\Exception\ConcurrentModificationException();
        }
        PellAwardRules::transition($before['definition'] ?? null, $definition, $kind);
        if (in_array($kind, ['revise_paid', 'allocate_paid'], true)) {
            $fact = $definition[$kind === 'revise_paid' ? 'paid_revision' : 'paid_allocation'];
            if (
                $fact['id'] !== $context->correlation->value ||
                LedgerSchema::hash($fact['basis']['award']) !== LedgerSchema::hash(self::position($before))
            ) {
                throw new \InvalidArgumentException();
            }
        }
        if ($kind === 'disburse') {
            $a = $definition['financial_actions'][count($definition['financial_actions']) - 1];
            if (
                !PellCreditAuthorization::matches($a, $before) ||
                $a['id'] !== $context->correlation->value ||
                $a['posted_on'] !== $context->effectiveAt
                    ->setTimezone(new \DateTimeZone($a['accounting']['timezone']))->format('Y-m-d') ||
                ($a['notice']['sent_at'] !== null &&
                    new \DateTimeImmutable($a['notice']['sent_at']) > $context->effectiveAt)
            ) {
                throw new \InvalidArgumentException();
            }
        }
        $event = PellAwardWasRecorded::occur(
            $this->stream($id)->aggregateId,
            [
                'definition' => $definition,
                'kind' => $kind,
                "operation_id" => $context->correlation->value,
                "basis_hash" => $basis,
                "input_hash" => $inputHash,
                "intent" => LedgerSchema::hash([
                    $definition,
                    $kind,
                    $context->reason,
                    $basis,
                    $inputHash,
                ]),
            ],
            ["__aggregate_type" => "pell_award"],
        )->withPlayhead($version + 1);
        $size = strlen(json_encode([$event->payload(), $event->metadata()], JSON_THROW_ON_ERROR));
        if (($before['stream_bytes'] ?? 0) + $size + 4096 > 2097152) {
            throw new \Domain\Shared\EventSourcing\HistoryReadLimitException(
                \Codefy\Framework\Helpers\trans('Resolve the bounded Pell history before another financial action.')
            );
        }
        $this->history->append(
            $this->stream($id),
            $context->correlation,
            $version,
            $context,
            [$event],
        );
        $this->records->save(
            $id,
            self::header($definition, $version + 1, (string) $event->eventId()),
            $version,
        );
        return [
            "id" => $id->value,
            "version" => $version + 1,
            "event_id" => (string) $event->eventId(),
        ];
    }
}
