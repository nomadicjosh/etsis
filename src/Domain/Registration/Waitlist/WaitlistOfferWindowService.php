<?php

declare(strict_types=1);

namespace Domain\Registration\Waitlist;

use Domain\Audit\Repository\AuditTrail;
use Domain\Communications\Service\MessageCipher;
use Domain\Registration\Repository\RegistrationWindowRepository;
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

use function Codefy\Framework\Helpers\trans;

/**
 * Reviewed, versioned term publications of waitlist seat offer windows. The authoritative history is the
 * term's stream in the single event journal; the latest publication is self-contained, so offer decisions
 * read only the verified head. Reviews and reads record nothing.
 */
final readonly class WaitlistOfferWindowService
{
    public const string DUTY = "sis:catalog:manage";
    private const int REVIEW_SECONDS = 1200;

    public function __construct(
        private RegistrationWindowRepository $terms,
        private HistoricalEventStore $history,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private MessageCipher $cipher,
    ) {
    }

    /**
     * Internal minimized read for offer decisions; callers authorize their own audience.
     *
     * @return array{publication_id:string,version:int,definition:array}|null
     */
    public function current(EntityId $term): ?array
    {
        $head = $this->history->latest(self::stream($term));
        if ($head === null) {
            return null;
        }
        return $this->verifiedHead($term, $head);
    }

    public function show(EntityId $term): array
    {
        $actor = $this->authorize();
        $code = $this->terms->term($term)["code"];
        $current = $this->current($term);
        $result = [
            "term" => ["id" => $term->value, "code" => $code],
            "definition" => $current["definition"] ?? null,
            "version" => $current["version"] ?? 0,
            "published" => $current !== null,
            "timezone" => $this->clock->now()->getTimezone()->getName(),
        ] + ($current === null ? [] : [
            "publication_id" => $current["publication_id"],
            "current_step" => TermOfferWindows::stepAt($current["definition"], $this->clock->now()),
        ]);
        $this->authorize($actor);
        return $result;
    }

    /** @param list<array{offer_hours:int,starts_at?:string}> $steps */
    public function review(EntityId $term, array $steps, int $version, #[\SensitiveParameter] string $reason): array
    {
        $actor = $this->authorize();
        $reason = $this->reason($reason);
        try {
            $steps = TermOfferWindows::steps($steps);
        } catch (\Throwable) {
            throw new ValidationException([[
                "field" => "steps",
                "message" => trans(
                    'Use one through five steps of 1 to 336 hours. The first applies from the start; '
                    . 'each later step needs a later start.'
                ),
            ]]);
        }
        return $this->transactions->run(function () use ($term, $steps, $version, $reason, $actor): array {
            $this->terms->lock($term);
            $this->authorize($actor);
            $current = $this->current($term);
            $head = $current["version"] ?? 0;
            if ($version < 0 || $version >= TermOfferWindows::MAXIMUM_VERSION || $version !== $head) {
                throw new ConcurrentModificationException(
                    trans('Reload this term\'s seat offer windows before reviewing.'),
                );
            }
            $definition = $this->definition($term, $steps);
            $data = [
                "kind" => "waitlist-offer-windows",
                "term_id" => $term->value,
                "actor_id" => $actor->value,
                "operation_id" => EntityId::generate()->value,
                "expected_version" => $version,
                "previous_publication_id" => $current["publication_id"] ?? null,
                "definition" => $definition,
                "reason" => $reason,
                "issued_at" => $this->clock->now()->getTimestamp(),
            ];
            $this->authorize($actor);
            return [
                "definition" => $definition,
                "version" => $version + 1,
                "publication_id" => $data["operation_id"],
                "reason" => $reason,
                "review_token" => $this->cipher->seal(json_encode($data, JSON_THROW_ON_ERROR)),
            ];
        });
    }

    public function publish(EntityId $term, #[\SensitiveParameter] string $token): void
    {
        $actor = $this->authorize();
        [$data, $operation] = $this->reviewed($term, $actor, $token);
        $this->transactions->run(function () use ($term, $data, $operation, $actor): void {
            $this->terms->lock($term);
            $this->authorize($actor);
            [$root, $accepted] = $this->replay($term, $operation, $actor);
            $hash = hash("sha256", json_encode($data, JSON_THROW_ON_ERROR));
            if ($accepted !== null) {
                $this->accepted($root, $operation, $hash);
                return;
            }
            $this->age($data);
            if (
                $root->playhead() !== $data["expected_version"] ||
                ($root->current()["publication_id"] ?? null) !== $data["previous_publication_id"] ||
                $this->definition($term, $data["definition"]["steps"]) !== $data["definition"]
            ) {
                throw new ConcurrentModificationException(
                    trans('The term\'s seat offer windows changed. Review again.'),
                );
            }
            $event = WaitlistOfferWindowsWerePublished::occur(
                new TermOfferWindowsId($term->value),
                [
                    "publication_id" => $operation->value,
                    "previous_publication_id" => $data["previous_publication_id"],
                    "definition" => $data["definition"],
                    "review_hash" => $hash,
                ],
                ["__aggregate_type" => TermOfferWindows::STREAM],
            )->withPlayhead($root->playhead() + 1);
            $this->history->append(
                self::stream($term),
                $operation,
                $root->playhead(),
                new EventContext($actor, $this->clock->now(), $operation, reason: $data["reason"]),
                [$event],
            );
            $this->audit->record($actor, "waitlist.offer_windows_published", $term);
            $this->authorize($actor);
            if ($this->history->verifyOperation($operation) !== 1) {
                throw new CorruptHistoryException();
            }
            $after = $this->current($term);
            if (($after["publication_id"] ?? null) !== $operation->value) {
                throw new ConcurrentModificationException(
                    trans('The term\'s seat offer windows changed before completion.'),
                );
            }
        });
    }

    /**
     * The publication this staff member confirmed under the reviewed proof. It repeats the proof, actor and
     * replay checks and records nothing.
     *
     * @return array{publication_id:string,version:int,definition:array}
     */
    public function published(EntityId $term, #[\SensitiveParameter] string $token): array
    {
        $actor = $this->authorize();
        [$data, $operation] = $this->reviewed($term, $actor, $token);
        return $this->transactions->run(function () use ($term, $data, $operation, $actor): array {
            $this->terms->lock($term);
            $this->authorize($actor);
            [$root, $accepted] = $this->replay($term, $operation, $actor);
            if ($accepted === null) {
                throw new RecordNotFoundException(
                    trans('These seat offer windows were not published. Review them again.'),
                );
            }
            $result = $this->accepted($root, $operation, hash("sha256", json_encode($data, JSON_THROW_ON_ERROR)));
            $this->authorize($actor);
            return $result + ["definition" => $accepted->event->payload()["definition"]];
        });
    }

    public function receipt(EntityId $term, EntityId $publication, bool $compare = false): array
    {
        $actor = $this->authorize();
        return $this->transactions->run(function () use ($term, $publication, $actor, $compare): array {
            $this->terms->lock($term);
            $this->authorize($actor);
            [$root, $accepted] = $this->replay($term, $publication, $actor);
            if ($accepted === null) {
                throw new RecordNotFoundException();
            }
            $this->audit->record($actor, "waitlist.offer_windows_receipt_read", $term);
            $this->authorize($actor);
            $result = [
                "publication_id" => $publication->value,
                "version" => $accepted->event->playhead(),
                "definition" => $accepted->event->payload()["definition"],
            ];
            if ($compare) {
                $latest = $root->current() ?? throw new CorruptHistoryException();
                $result["current"] = [
                    "publication_id" => $latest["publication_id"],
                    "version" => $root->playhead(),
                    "definition" => $latest["definition"],
                ];
            }
            return $result;
        });
    }

    public function page(EntityId $term, ?string $cursor = null): array
    {
        $actor = $this->authorize();
        $this->terms->term($term);
        $head = $this->current($term);
        $page = $this->history->page(self::stream($term), $cursor, 20);
        if ($page->throughVersion > ($head["version"] ?? 0)) {
            throw new CorruptHistoryException();
        }
        $items = [];
        foreach ($page->events as $stored) {
            $p = $stored->event->payload();
            if (!$stored->event instanceof WaitlistOfferWindowsWerePublished) {
                throw new CorruptHistoryException();
            }
            TermOfferWindows::validate($p);
            if (
                $p["definition"]["term_id"] !== $term->value || $stored->operation?->value !== $p["publication_id"]
                || $this->history->verifyOperation(new EntityId($p["publication_id"])) !== 1
            ) {
                throw new CorruptHistoryException();
            }
            $items[] = [
                "publication_id" => $p["publication_id"],
                "position" => $stored->event->playhead(),
                "version" => $stored->event->playhead(),
                "definition" => $p["definition"],
                "reason" => $stored->context->reason,
                "recorded_at" => $stored->recordedAt->format(DATE_ATOM),
            ];
        }
        $this->authorize($actor);
        return [
            "term_id" => $term->value,
            "cursor" => $cursor,
            "through_version" => $page->throughVersion,
            "items" => $items,
            "next_cursor" => $page->nextCursor,
        ];
    }

    public static function stream(EntityId $term): StreamReference
    {
        return new StreamReference(new TermOfferWindowsId($term->value), TermOfferWindows::STREAM);
    }

    /** @return array{publication_id:string,version:int,definition:array} */
    private function verifiedHead(EntityId $term, StoredEvent $head): array
    {
        if (!$head->event instanceof WaitlistOfferWindowsWerePublished) {
            throw new CorruptHistoryException();
        }
        $p = $head->event->payload();
        TermOfferWindows::validate($p);
        if (
            $p["definition"]["term_id"] !== $term->value || $head->operation?->value !== $p["publication_id"]
            || $head->context->reason === null
        ) {
            throw new CorruptHistoryException();
        }
        return [
            "publication_id" => $p["publication_id"],
            "version" => $head->event->playhead(),
            "definition" => $p["definition"],
        ];
    }

    /** @return array{0: array<string, mixed>, 1: EntityId} */
    private function reviewed(EntityId $term, EntityId $actor, #[\SensitiveParameter] string $token): array
    {
        try {
            if (strlen($token) > 32768) {
                throw new \InvalidArgumentException();
            }
            $data = json_decode($this->cipher->open($token), true, 12, JSON_THROW_ON_ERROR);
            if (
                !is_array($data) || ($data["kind"] ?? null) !== "waitlist-offer-windows"
                || ($data["term_id"] ?? null) !== $term->value
                || TermOfferWindows::definition($data["definition"] ?? null) !== $data["definition"]
            ) {
                throw new \InvalidArgumentException();
            }
            $operation = new EntityId($data["operation_id"]);
        } catch (\Throwable) {
            throw new ValidationException([[
                "field" => "review_token",
                "message" => trans('Review these seat offer windows again.'),
            ]]);
        }
        if ($data["actor_id"] !== $actor->value) {
            throw new AccessDeniedException(trans('This review belongs to another staff member.'));
        }
        return [$data, $operation];
    }

    /** @return array{publication_id:string,version:int} */
    private function accepted(TermOfferWindows $root, EntityId $operation, string $hash): array
    {
        $old = $root->operation($operation->value) ?? throw new CorruptHistoryException();
        if (!hash_equals($old["review_hash"], $hash)) {
            throw new ConcurrentModificationException(trans('This operation belongs to another review.'));
        }
        return ["publication_id" => $old["publication_id"], "version" => $old["version"]];
    }

    /** @return array{TermOfferWindows, ?StoredEvent} */
    private function replay(EntityId $term, EntityId $operation, EntityId $actor): array
    {
        $root = TermOfferWindows::root(new TermOfferWindowsId($term->value));
        $cursor = null;
        $budget = new HistoryReadBudget(50, 1000);
        $accepted = null;
        do {
            $page = $budget->page($this->history, self::stream($term), $cursor);
            foreach ($page->events as $stored) {
                $root->acceptHistorical($stored->event);
                if ($stored->event->payload()["publication_id"] === $operation->value) {
                    $accepted = $stored;
                }
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        if ($accepted !== null) {
            if ($accepted->context->actor?->value !== $actor->value) {
                throw new RecordNotFoundException();
            }
            if (
                $accepted->operation?->value !== $operation->value || $accepted->context->origin !== "command"
                || $accepted->context->correlation?->value !== $operation->value
                || $accepted->context->reason === null || $this->history->verifyOperation($operation) !== 1
            ) {
                throw new CorruptHistoryException();
            }
        }
        $this->authorize($actor);
        return [$root, $accepted];
    }

    private function definition(EntityId $term, array $steps): array
    {
        return TermOfferWindows::definition([
            "term_id" => $term->value,
            "term_code" => $this->terms->term($term)["code"],
            "timezone" => $this->clock->now()->getTimezone()->getName(),
            "steps" => $steps,
        ]);
    }

    private function age(array $data): void
    {
        $age = $this->clock->now()->getTimestamp() - $data["issued_at"];
        if ($age < 0 || $age >= self::REVIEW_SECONDS) {
            throw new ConcurrentModificationException(trans('This review expired. Review the current windows again.'));
        }
    }

    private function reason(#[\SensitiveParameter] string $reason): string
    {
        $reason = trim($reason);
        if (
            $reason === "" || mb_strlen($reason) > 1000 || !mb_check_encoding($reason, "UTF-8")
            || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $reason)
        ) {
            throw new ValidationException([[
                "field" => "reason",
                "message" => trans('Enter a reason, up to 1,000 characters.'),
            ]]);
        }
        return $reason;
    }

    private function authorize(?EntityId $expected = null): EntityId
    {
        $actor = $this->access->requirePermission(self::DUTY);
        if ($expected !== null && $expected->value !== $actor->value) {
            throw new AccessDeniedException(trans('The catalog account changed.'));
        }
        return $actor;
    }
}
