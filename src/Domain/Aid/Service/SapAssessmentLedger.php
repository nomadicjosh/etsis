<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Aid\Event\SapAssessmentWasRecorded;
use Domain\Aid\Repository\SapAssessmentRepository;
use Domain\Aid\ValueObject\SapAssessmentId;
use Domain\Aid\ValueObject\SapRules;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\ValueObject\DerivedIdentity;
use Domain\Shared\ValueObject\EntityId;

final readonly class SapAssessmentLedger
{
    public function __construct(public SapAssessmentRepository $records, private HistoricalEventStore $history)
    {
    }
    private function stream(EntityId $id): StreamReference
    {
        return new StreamReference(new SapAssessmentId($id->value), 'sap_assessment');
    }
    public static function studentId(EntityId $pursuit, EntityId $term): EntityId
    {
        return DerivedIdentity::from($pursuit, 'sis.sap_assessment:' . $term->value);
    }
    public function load(EntityId $id, ?HistoryReadBudget $budget = null): ?array
    {
        $row = $this->records->find($id);
        $budget ??= new HistoryReadBudget(maximumEvents: 64, maximumBytes: 1048576, maximumMilliseconds: 2000);
        $cursor = null;
        $items = [];
        $old = null;
        do {
            $page = $budget->page($this->history, $this->stream($id), $cursor);
            foreach ($page->events as $stored) {
                $event = $stored->event;
                $p = $event->payload();
                $context = $stored->context;
                if (
                    !($event instanceof SapAssessmentWasRecorded) || count($items) >= 64 ||
                    (string) $event->aggregateId() !== $id->value || $event->playhead() !== count($items) + 1 ||
                    $context->actor === null || $context->reason === null || $context->origin !== 'command' ||
                    $context->correlation?->value !== $p['operation_id'] ||
                    $p['intent'] !== LedgerSchema::hash([
                        $p['definition'], $context->reason, $p['basis_hash'], $p['input_hash'],
                    ])
                ) {
                    throw new CorruptHistoryException();
                }
                SapRules::transition($old, $p['definition']);
                $old = $p['definition'];
                if (
                    $old['kind'] === 'schedule' && $id->value !==
                    \Domain\Aid\ValueObject\SapPolicyRules::scheduleId(new EntityId($old['program']['id']))->value
                ) {
                    throw new CorruptHistoryException();
                }
                if (
                    $old['kind'] === 'student' && $id->value !== self::studentId(
                        new EntityId($old['pursuit_id']),
                        new EntityId($old['term']['id']),
                    )->value
                ) {
                    throw new CorruptHistoryException();
                }
                $items[] = ['version' => $event->playhead(), 'event_id' => (string) $event->eventId(),
                    'definition' => $old, 'actor_id' => $context->actor->value, 'reason' => $context->reason,
                    'operation_id' => $p['operation_id'], 'basis_hash' => $p['basis_hash'],
                        'input_hash' => $p['input_hash'],
                    'recorded_at' => $stored->recordedAt->format(DATE_ATOM)];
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
        $expected = self::header($old, $last['version'], $last['event_id']);
        foreach ($expected as $key => $value) {
            $actual = in_array($key, ['version', 'active'], true) ? (int) $row[$key] : $row[$key];
            if ($actual !== $value) {
                throw new CorruptHistoryException();
            }
        }
        return ['id' => $id->value, 'version' => $last['version'], 'definition' => $old, 'history' => $items];
    }
    private static function header(array $d, int $version, string $event): array
    {
        return ['version' => $version, 'event_id' => $event, 'source_hash' => LedgerSchema::hash($d),
            'kind' => $d['kind'], 'name' => $d['name'], 'program_id' => $d['program']['id'],
            'term_id' => $d['term']['id'] ?? null, 'active' => (int) ($d['active'] ?? !$d['voided']),
            'student_id' => $d['student_id'] ?? null];
    }
    public function record(
        EntityId $id,
        array $d,
        int $version,
        string $basis,
        string $inputHash,
        EventContext $context
    ): array {
        $old = $this->load($id);
        $size = strlen(json_encode($d, JSON_THROW_ON_ERROR)) + 2048;
        foreach ($old['history'] ?? [] as $record) {
            $size += strlen(json_encode($record['definition'], JSON_THROW_ON_ERROR)) + 2048;
        }
        if ($size > 900000) {
            throw new \Domain\Shared\EventSourcing\HistoryReadLimitException();
        }
        $event = SapAssessmentWasRecorded::occur(
            $this->stream($id)->aggregateId,
            ['definition' => $d, 'operation_id' => $context->correlation->value,
                'basis_hash' => $basis, 'input_hash' => $inputHash,
                'intent' => LedgerSchema::hash([$d, $context->reason, $basis, $inputHash])],
            ['__aggregate_type' => 'sap_assessment']
        )->withPlayhead($version + 1);
        $this->history->append($this->stream($id), $context->correlation, $version, $context, [$event]);
        $this->records->save($id, self::header($d, $version + 1, (string) $event->eventId()), $version);
        return ['id' => $id->value, 'version' => $version + 1, 'event_id' => (string) $event->eventId()];
    }
}
