<?php

declare(strict_types=1);

namespace Domain\EnrollmentAgreement\Service;

use Domain\EnrollmentAgreement\Event\AgreementTemplateWasRecorded;
use Domain\EnrollmentAgreement\Event\StudentAgreementWasRecorded;
use Domain\EnrollmentAgreement\Repository\AgreementRepository;
use Domain\EnrollmentAgreement\ValueObject\AgreementSchema;
use Domain\EnrollmentAgreement\ValueObject\AgreementTemplateId;
use Domain\EnrollmentAgreement\ValueObject\StudentAgreementId;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventEvidence;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;

final readonly class AgreementLedger
{
    public function __construct(
        public AgreementRepository $records,
        private HistoricalEventStore $history,
        private HistoricalEventEvidence $evidence,
    ) {
    }

    private function stream(bool $template, EntityId $id): StreamReference
    {
        return $template
        ? new StreamReference(new AgreementTemplateId($id->value), 'enrollment_agreement_template')
        : new StreamReference(new StudentAgreementId($id->value), 'student_enrollment_agreement');
    }

    public static function budget(): HistoryReadBudget
    {
        return new HistoryReadBudget(
            maximumPages: 100,
            maximumEvents: 1000,
            maximumBytes: 8388608,
            maximumMilliseconds: 5000
        );
    }

    public function load(bool $template, EntityId $id, HistoryReadBudget $budget): ?array
    {
        $row = $this->records->find($template, $id);
        $state = null;
        $last = null;
        $cursor = null;
        $version = 0;
        $decisions = [];
        do {
            $page = $budget->page($this->history, $this->stream($template, $id), $cursor);
            foreach ($page->events as $stored) {
                $p = $stored->event->payload();
                AgreementSchema::event($p, $template);
                $reason = $stored->context->reason;
                if (
                    $stored->event->playhead() !== ++$version || $stored->context->actor === null
                    || $stored->context->origin !== 'command'
                    || $stored->context->correlation?->value !== $p['operation_id']
                    || $p['intent'] !== LedgerSchema::hash([$p['action'], $p['definition'], $reason])
                    || (!in_array($p['action'], ['sign', 'decline'], true) && $reason === null)
                ) {
                    throw new CorruptHistoryException();
                }
                AgreementSchema::transition($state, $p['definition'], $p['action']);
                if (
                    in_array($p['action'], ['sign', 'decline'], true)
                    && $stored->context->actor->value !== $p['definition']['owner_id']
                ) {
                    throw new CorruptHistoryException();
                }
                if (
                    $p['action'] === 'sign' && $p['definition']['signature']['recorded_at']
                    !== $stored->context->effectiveAt?->format(DATE_ATOM)
                ) {
                    throw new CorruptHistoryException();
                }
                $state = $p['definition'];
                if (!$template) {
                    $decisions[] = ['action' => $p['action'], 'version' => $version,
                        'recorded_at' => $stored->recordedAt->format(DATE_ATOM)];
                }
                $last = $stored;
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        if ($row === null && $last === null) {
            return null;
        }
        if (
            $row === null || $last === null || (int) $row['version'] !== $version
            || $row['event_id'] !== (string) $last->event->eventId()
            || !hash_equals($row['source_hash'], LedgerSchema::hash($state))
        ) {
            throw new CorruptHistoryException();
        }
        $projection = $this->projection($template, $state);
        foreach ($projection as $key => $value) {
            if ($row[$key] !== $value) {
                throw new CorruptHistoryException();
            }
        }
        if (!$template) {
            $reference = $state['template'];
            $source = $this->evidence->recordedEvent(new EntityId($reference['event_id']));
            if (
                !$source->event instanceof AgreementTemplateWasRecorded
                || (string) $source->event->aggregateId() !== $reference['id']
                || $source->event->playhead() !== $reference['version']
                || $source->event->payload()['definition'] !== $reference['definition']
            ) {
                throw new CorruptHistoryException();
            }
        }
        $budget->checkTime();
        return ['id' => $id->value, 'version' => $version, 'event_id' => (string) $last->event->eventId(),
            'definition' => $state] + ($template ? [] : ['history' => $decisions]);
    }

    public function replacementId(
        array $original,
        HistoryReadBudget $budget,
        bool $currentRead = false
    ): ?string {
        $student = new EntityId($original['definition']['student_id']);
        $term = new EntityId($original['definition']['term_id']);
        $after = null;
        do {
            $rows = $this->records->page(false, $student, $after, $term, $currentRead);
            foreach (array_slice($rows, 0, 20) as $row) {
                $after = new EntityId($row['id']);
                if ($row['id'] === $original['id']) {
                    continue;
                }
                // A current SQL read can see a new routing row before a repeatable-read snapshot sees its history.
                $candidate = $this->load(false, $after, $budget) ?? throw new ConcurrentModificationException();
                if ($candidate['definition']['replaces_id'] === $original['id']) {
                    if (
                        $candidate['definition']['person_id'] !== $original['definition']['person_id']
                        || $candidate['definition']['student_id'] !== $student->value
                        || $candidate['definition']['term_id'] !== $term->value
                    ) {
                        throw new CorruptHistoryException();
                    }
                    return $candidate['id'];
                }
            }
        } while (count($rows) > 20);
        return null;
    }

    private function projection(bool $template, array $d): array
    {
        return $template ? ['title' => $d['title']] : ['student_id' => $d['student_id'],
            'person_id' => $d['person_id'], 'term_id' => $d['term_id'], 'template_id' => $d['template']['id'],
            'status' => $d['status']];
    }

    public function append(
        bool $template,
        EntityId $id,
        string $action,
        array $definition,
        int $expected,
        string $requestHash,
        EventContext $context,
    ): void {
        $stream = $this->stream($template, $id);
        $class = $template ? AgreementTemplateWasRecorded::class : StudentAgreementWasRecorded::class;
        $event = $class::occur(
            $stream->aggregateId,
            ['action' => $action, 'definition' => $definition,
            'operation_id' => $context->correlation->value,
            'intent' => LedgerSchema::hash([$action, $definition, $context->reason]), 'request_hash' => $requestHash],
            ['__aggregate_type' => $stream->type]
        )->withPlayhead($expected + 1);
        $this->history->append($stream, $context->correlation, $expected, $context, [$event]);
        $this->records->save($template, $id, $this->projection($template, $definition) + [
            'version' => $expected + 1, 'event_id' => (string) $event->eventId(),
            'source_hash' => LedgerSchema::hash($definition)], $expected);
    }

    public function recordedDecision(
        EntityId $operation,
        EntityId $actor,
        bool $template,
        ?string $expected = null,
    ): ?array {
        $events = $this->evidence->operationEvents($operation);
        $stored = $events[0] ?? null;
        $class = $template ? AgreementTemplateWasRecorded::class : StudentAgreementWasRecorded::class;
        if (
            $stored === null || count($events) !== 1 || !$stored->event instanceof $class
            || $stored->context->actor?->value !== $actor->value
        ) {
            return null;
        }
        $p = $stored->event->payload();
        AgreementSchema::event($p, $template);
        if (
            $stored->operation?->value !== $operation->value || $p['operation_id'] !== $operation->value
            || $stored->context->correlation?->value !== $operation->value || $stored->context->origin !== 'command'
            || $p['intent'] !== LedgerSchema::hash([$p['action'], $p['definition'], $stored->context->reason])
        ) {
            throw new CorruptHistoryException();
        }
        if ($expected !== null && !hash_equals($p['request_hash'], $expected)) {
            return null;
        }
        return [
            'id' => (string) $stored->event->aggregateId(),
            'version' => $stored->event->playhead(),
            'action' => $p['action'],
            'operation_id' => $operation->value,
            'recorded_at' => $stored->recordedAt->format(DATE_ATOM),
            'definition' => $p['definition'],
        ];
    }

    public function receipt(bool $template, EntityId $id, EntityId $operation, EntityId $actor, string $hash): ?array
    {
        $events = $this->evidence->operationEvents($operation);
        if ($events === null) {
            return null;
        }
        $stored = count($events) === 1 ? $events[0] : throw new CorruptHistoryException();
        $class = $template ? AgreementTemplateWasRecorded::class : StudentAgreementWasRecorded::class;
        if (
            !$stored->event instanceof $class || (string) $stored->event->aggregateId() !== $id->value
            || $stored->context->actor?->value !== $actor->value
            || !hash_equals($stored->event->payload()['request_hash'], $hash)
        ) {
            throw new CorruptHistoryException();
        }
        return ['id' => $id->value, 'operation_id' => $operation->value,
            'version' => $stored->event->playhead(), 'action' => $stored->event->payload()['action'],
            'status' => $template ? 'published' : $stored->event->payload()['definition']['status']];
    }
}
