<?php

declare(strict_types=1);

namespace Domain\Gradebook\Service;

use Closure;
use DateTimeImmutable;
use Domain\Audit\Repository\AuditTrail;
use Domain\Communications\Service\MessageCipher;
use Domain\Gradebook\Event\GradingScaleWasChanged;
use Domain\Gradebook\GradingScale;
use Domain\Gradebook\Repository\GradingScaleRepository;
use Domain\Gradebook\ValueObject\GradingScaleDefinition;
use Domain\Gradebook\ValueObject\GradingScaleSnapshot;
use Domain\Gradebook\ValueObject\GradingScaleId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Throwable;

final readonly class GradingScaleService
{
    public const string GLOBAL_ID = "01K00000000000000000000000";
    public function __construct(
        private GradingScaleRepository $repository,
        private HistoricalEventStore $history,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private MessageCipher $cipher,
        private Clock $clock,
    ) {
    }
    /** Internal policy resolution. The calling workflow must authorize its read first.
     * @return array<string,mixed>
     */
    public function resolve(?EntityId $program = null, ?HistoryReadBudget $budget = null): array
    {
        if ($program !== null) {
            $this->repository->requireProgram($program);
            $state = $this->state($program, $budget);
            if ($state->definition() !== null) {
                return new GradingScaleSnapshot([
                    "source" => "program",
                    "program_id" => $program->value,
                    "version_id" => $state->versionId(),
                    "maximum_milli" => new GradingScaleDefinition($state->definition())->maximum(),
                    "is_default" => false,
                    "definition" => $state->definition(),
                ])->data;
            }
        }
        $global = $this->state(null, $budget);
        $d = new GradingScaleDefinition($global->definition() ?? ["grades" => []]);
        return new GradingScaleSnapshot([
            "source" => $d->definition["grades"] === [] ? "default" : "global",
            "program_id" => null,
            "version_id" => $global->versionId(),
            "maximum_milli" => $d->maximum(),
            "is_default" => $d->definition["grades"] === [],
            "definition" => $d->definition,
        ])->data;
    }
    /** Internal immutable read; the academic workflow must authorize student access first.
     * @return array<string,mixed>
     */
    public function publication(
        ?EntityId $program,
        EntityId $version,
        ?HistoryReadBudget $budget = null,
    ): array {
        $budget ??= new HistoryReadBudget(maximumBytes: 4194304, maximumMilliseconds: 5000);
        $stream = $this->stream($program);
        $root = GradingScale::root($stream->aggregateId);
        $cursor = null;
        $found = null;
        do {
            $page = $budget->page($this->history, $stream, $cursor);
            foreach ($page->events as $stored) {
                $root->acceptHistorical($stored->event);
                $p = $stored->event->payload();
                if ($p["version_id"] === $version->value) {
                    $found = $p["definition"];
                }
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        if ($found === null) {
            throw new \Domain\Shared\Exception\RecordNotFoundException("Published grade scale not found.");
        }
        $rows = $this->repository->grades($version);
        $scaleId = $program === null ? self::GLOBAL_ID : $program->value;
        if (count($rows) !== count($found["grades"])) {
            throw new CorruptHistoryException();
        }
        foreach ($rows as $i => $r) {
            $facts = array_intersect_key(
                $r,
                array_flip([
                    "code",
                    "min_score_milli",
                    "max_score_milli",
                    "points_milli",
                    "passes",
                    "counts_gpa",
                ]),
            );
            if ($r["scale_id"] !== $scaleId || !$this->same($facts, $found["grades"][$i])) {
                throw new CorruptHistoryException();
            }
        }
        return [
            "definition" => $found,
            "grades" => $rows,
            "program_id" => $program?->value,
            "version_id" => $version->value,
        ];
    }
    /** @return array<string,mixed> */
    public function view(?EntityId $program = null): array
    {
        $actor = $this->access->requirePermission('sis:catalog:manage');
        return $this->transactions->run(function () use ($actor, $program): array {
            $this->lockEditor($program, $actor);
            $budget = new HistoryReadBudget();
            $current = $this->resolve($program, $budget);
            $global = $current['source'] === 'program' ? $this->resolve(null, $budget) : $current;
            $source = $program === null ? $current['version_id']
                : ($this->repository->current($program)['version_id'] ?? null);
            $this->requireActor($actor);

            return [
                'scale' => $current,
                'global_scale' => $global,
                'program_id' => $program?->value,
                'revision' => $this->revision($program, $source, $global['version_id']),
            ];
        });
    }

    private function lockEditor(?EntityId $program, EntityId $actor): void
    {
        $this->repository->lockScope(null);
        if ($program !== null) {
            $this->repository->lockScope($program);
        }
        $this->requireActor($actor);
    }

    private function revision(?EntityId $program, ?string $source, ?string $global): string
    {
        return hash('sha256', json_encode([$program?->value, $source, $global], JSON_THROW_ON_ERROR));
    }

    private function checkRevision(?EntityId $program, GradingScale $state, string $revision): void
    {
        $version = $state->versionId();
        $global = $program === null ? $version : $this->state(null)->versionId();
        if (!hash_equals($this->revision($program, $version, $global), $revision)) {
            throw new ConcurrentModificationException('The grading scale changed. Open it again before reviewing.');
        }
    }

    /** @return array<string,mixed> */
    public function review(
        ?EntityId $program,
        ?GradingScaleDefinition $definition,
        #[\SensitiveParameter] string $reason,
        string $revision,
    ): array {
        $actor = $this->access->requirePermission("sis:catalog:manage");
        if (
            trim($reason) === "" ||
            mb_strlen($reason) > 1000 ||
            !mb_check_encoding($reason, "UTF-8") ||
            preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $reason)
        ) {
            throw new ValidationException([
                [
                    "field" => "reason",
                    "message" => "Enter a reason for this grading policy change, up to 1,000 characters.",
                ],
            ]);
        }
        if (
            ($definition !== null && $definition->definition["grades"] === []) ||
            ($program === null && $definition === null)
        ) {
            throw new ValidationException([
                [
                    "field" => "definition",
                    "message" =>
                        $program === null
                            ? "Add at least one grade to the global scale."
                            : "Add at least one grade to the program scale, or choose the global scale.",
                ],
            ]);
        }
        return $this->transactions->run(function () use ($program, $definition, $reason, $actor, $revision): array {
            $this->lockEditor($program, $actor);
            $state = $this->state($program);
            $this->checkRevision($program, $state, $revision);
            $op = EntityId::generate();
            $data = [
                "kind" => "grading-scale-review.v1",
                "revision" => $revision,
                "program_id" => $program?->value,
                "actor_id" => $actor->value,
                "operation_id" => $op->value,
                "expected_version" => $state->playhead(),
                "previous_version_id" => $state->versionId(),
                "definition" => $definition?->definition,
                "reason" => $reason,
                "effective_at" => $this->clock->now()->format(DATE_ATOM),
            ];
            return $data + ["review_token" => $this->cipher->seal(json_encode($data, JSON_THROW_ON_ERROR))];
        });
    }
    /** @return array{operation_id:string,first_version:int,last_version:int,event_ids:list<string>} */
    public function commit(?EntityId $program, #[\SensitiveParameter] string $token): array
    {
        $actor = $this->access->requirePermission("sis:catalog:manage");
        $data = $this->reviewed($program, $actor, $token);
        return $this->transactions->run(function () use ($program, $data, $actor): array {
            $this->lockEditor($program, $actor);
            $state = $this->state($program);
            // A previously accepted operation still resolves through the store's exact retry receipt.
            if ($state->playhead() <= $data['expected_version']) {
                if (!is_string($data['revision'] ?? null)) {
                    throw new InvalidArgumentException('Review this grading scale again.');
                }
                $this->checkRevision($program, $state, $data['revision']);
            }
            $op = new EntityId($data["operation_id"]);
            $event = GradingScaleWasChanged::occur(
                new GradingScaleId($program === null ? self::GLOBAL_ID : $program->value),
                [
                    "version_id" => $op->value,
                    "previous_version_id" => $data["previous_version_id"],
                    "definition" => $data["definition"],
                ],
                ["__aggregate_type" => "grading_scale"],
            )->withPlayhead($data["expected_version"] + 1);
            $receipt = $this->history->append(
                $this->stream($program),
                $op,
                $data["expected_version"],
                new EventContext(
                    $actor,
                    new DateTimeImmutable($data["effective_at"]),
                    $op,
                    reason: $data["reason"],
                ),
                [$event],
            );
            if ($receipt["event_ids"] === [(string) $event->eventId()]) {
                $this->repository->save($program, $op, $receipt["last_version"], $data["definition"]);
                $this->audit->record(
                    $actor,
                    "grading_scale.changed",
                    $program ?? new EntityId(self::GLOBAL_ID),
                );
            }
            $this->requireActor($actor);
            return $receipt;
        });
    }

    /** @return array<string,mixed> */
    public function receipt(?EntityId $program, EntityId $operation): array
    {
        $actor = $this->access->requirePermission('sis:catalog:manage');
        return $this->transactions->run(function () use ($program, $operation, $actor): array {
            $this->repository->lockScope($program);
            $this->requireActor($actor);
            $match = $this->recorded($program, $operation, $actor);
            $definition = $match->event->payload()['definition'];
            $this->audit->record($actor, 'grading_scale.receipt_read', $operation);
            $this->requireActor($actor);

            return [
                'operation_id' => $operation->value,
                'program_id' => $program?->value,
                'version' => $match->event->playhead(),
                'recorded_at' => $match->recordedAt->format(DATE_ATOM),
                'inherits_global' => $definition === null,
                'grade_count' => count($definition['grades'] ?? []),
            ];
        });
    }

    /**
     * The change this actor recorded under the reviewed proof, exactly as commit() returns it: the store's
     * one-event receipt. It repeats commit's proof checks and editor lock and records nothing.
     *
     * @return array{operation_id:string,first_version:int,last_version:int,event_ids:list<string>}
     */
    public function confirmation(?EntityId $program, #[\SensitiveParameter] string $token): array
    {
        $actor = $this->access->requirePermission("sis:catalog:manage");
        $data = $this->reviewed($program, $actor, $token);
        return $this->transactions->run(function () use ($program, $data, $actor): array {
            $this->lockEditor($program, $actor);
            $operation = new EntityId($data["operation_id"]);
            $match = $this->recorded($program, $operation, $actor);
            $this->requireActor($actor);
            return [
                "operation_id" => $operation->value,
                "first_version" => $match->event->playhead(),
                "last_version" => $match->event->playhead(),
                "event_ids" => [(string) $match->event->eventId()],
            ];
        });
    }

    /**
     * Opens a grading-scale review proof issued to this actor for this scope.
     *
     * @return array<string, mixed>
     */
    private function reviewed(?EntityId $program, EntityId $actor, #[\SensitiveParameter] string $token): array
    {
        try {
            if (strlen($token) > 65536) {
                throw new InvalidArgumentException();
            }
            $data = json_decode($this->cipher->open($token), true, 12, JSON_THROW_ON_ERROR);
            if (
                !is_array($data) ||
                ($data["kind"] ?? null) !== "grading-scale-review.v1" ||
                ($data["program_id"] ?? null) !== $program?->value
            ) {
                throw new InvalidArgumentException();
            }
        } catch (Throwable) {
            throw new InvalidArgumentException("Review this grading scale again.");
        }
        if ($data["actor_id"] !== $actor->value) {
            throw new AccessDeniedException("This review belongs to another staff member.");
        }
        return $data;
    }

    /** The one verified command event recorded for this operation by this actor, or not found. */
    private function recorded(?EntityId $program, EntityId $operation, EntityId $actor): StoredEvent
    {
        $match = null;
        $this->state($program, observe: static function (StoredEvent $entry) use (&$match, $operation): void {
            if ($entry->event->payload()['version_id'] !== $operation->value) {
                return;
            }
            if (
                $match !== null || $entry->operation?->value !== $operation->value
                || $entry->context->correlation?->value !== $operation->value
                || $entry->context->origin !== 'command'
            ) {
                throw new CorruptHistoryException();
            }
            $match = $entry;
        });
        if ($match === null || $match->context->actor?->value !== $actor->value) {
            throw new RecordNotFoundException();
        }
        if ($this->history->verifyOperation($operation) !== 1) {
            throw new CorruptHistoryException();
        }
        return $match;
    }

    private function requireActor(EntityId $actor): void
    {
        if ($this->access->requirePermission('sis:catalog:manage')->value !== $actor->value) {
            throw new AccessDeniedException();
        }
    }

    private function stream(?EntityId $program): StreamReference
    {
        return new StreamReference(
            new GradingScaleId($program === null ? self::GLOBAL_ID : $program->value),
            "grading_scale",
        );
    }
    private function state(
        ?EntityId $program,
        ?HistoryReadBudget $budget = null,
        ?Closure $observe = null,
    ): GradingScale {
        $budget ??= new HistoryReadBudget();
        $state = GradingScale::root(
            new GradingScaleId($program === null ? self::GLOBAL_ID : $program->value),
        );
        $cursor = null;
        do {
            $page = $budget->page($this->history, $this->stream($program), $cursor);
            foreach ($page->events as $e) {
                $state->acceptHistorical($e->event);
                $observe?->__invoke($e);
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        $r = $this->repository->current($program);
        if (
            ($r === null && $state->playhead() !== 0) ||
            ($r !== null &&
                ($r["position"] !== $state->playhead() ||
                    $r["version_id"] !== $state->versionId() ||
                    !$this->same($r["definition"], $state->definition())))
        ) {
            throw new CorruptHistoryException();
        }
        return $state;
    }
    private function same(mixed $a, mixed $b): bool
    {
        if (!is_array($a) || !is_array($b)) {
            return $a === $b;
        }
        if (count($a) !== count($b) || array_is_list($a) !== array_is_list($b)) {
            return false;
        }
        foreach ($a as $k => $v) {
            if (!array_key_exists($k, $b) || !$this->same($v, $b[$k])) {
                return false;
            }
        }
        return true;
    }
}
