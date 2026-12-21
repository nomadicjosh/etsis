<?php

declare(strict_types=1);

namespace Domain\Gradebook\Service;

use Domain\Access\Repository\AccessRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Gradebook\Event\GradeComparisonPolicyWasPublished;
use Domain\Gradebook\GradeComparisonPolicy;
use Domain\Gradebook\ValueObject\GradeComparisonPolicyId;
use Domain\Gradebook\ValueObject\CourseworkGradePolicy;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;

final readonly class GradeComparisonPolicyService
{
    public const string PERMISSION = "sis:gradebook:calculation-policy:publish";
    public function __construct(
        private HistoricalEventStore $history,
        private StudentAccess $access,
        private AccessRepository $roles,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private ReviewProof $proofs,
        private \Domain\Gradebook\Repository\GradeComparisonPolicyState $state,
    ) {
    }
    public function view(): array
    {
        $actor = $this->authorize();
        $result = $this->current();
        $this->authorize($actor);
        return $result;
    }
    /** Internal institutional rules; the caller authorizes the employee or maintenance context. */
    public function current(?HistoryReadBudget $budget = null): array
    {
        $counter = $this->state->current();
        $root = $this->restore($budget ?? $this->budget());
        if ($root->playhead() !== $counter) {
            throw new ConcurrentModificationException(
                \Codefy\Framework\Helpers\trans(
                    "The grade-comparison policy changed or its source disagrees. Refresh it.",
                ),
            );
        }
        return $this->describe($root);
    }

    private function describe(GradeComparisonPolicy $root): array
    {
        $records = $root->records();
        $last = $records[array_key_last($records)] ?? null;
        return [
            "publication_id" => $last["publication_id"] ?? null,
            "version" => $root->playhead(),
            "rules" => $last["rules"] ?? CourseworkGradePolicy::DEFAULT,
        ];
    }
    /** Authorizing gradebook/academic callers retain the applied rules and reference together. */
    public function resolve(array $settings, bool $includeInstitution = false): array
    {
        $inherited = $settings["grade_policy"] === null;
        $institution = $inherited || $includeInstitution ? $this->current() : null;
        $settings["grade_policy_scope"] = $inherited ? "institution" : "section";
        $settings["grade_policy_reference"] = [
            "scope" => $settings["grade_policy_scope"],
            "publication_id" => $inherited ? $institution["publication_id"] : null,
            "version" => $inherited ? $institution["version"] : null,
        ];
        if ($inherited) {
            $settings["grade_policy"] = $institution["rules"];
        }
        if ($includeInstitution) {
            $settings["institutional_grade_policy"] = $institution;
        }
        return $settings;
    }
    public function review(array $rules, int $version, #[\SensitiveParameter] string $reason): array
    {
        $actor = $this->authorize();
        $rules = new CourseworkGradePolicy($rules);
        $reason = CourseworkGradePolicy::reason($reason);
        $current = $this->current();
        if ($current["version"] !== $version) {
            throw new ConcurrentModificationException(
                \Codefy\Framework\Helpers\trans("The grade-comparison policy changed. Reload it."),
            );
        }
        $operation = EntityId::generate();
        $intent = CourseworkGradePolicy::hash([$rules->facts, $reason]);
        $this->authorize($actor);
        return [
            "publication_id" => $operation->value,
            "version" => $version,
            "rules" => $rules->facts,
            "reason" => $reason,
            "review_token" => $this->proofs->issue(
                "grade-comparison-policy",
                "publish",
                new EntityId(GradeComparisonPolicy::ID),
                $actor,
                $operation,
                CourseworkGradePolicy::hash([$intent, $version]),
            ),
        ];
    }
    public function publish(
        EntityId $operation,
        array $rules,
        int $version,
        #[\SensitiveParameter] string $reason,
        #[\SensitiveParameter] string $token,
    ): array {
        $actor = $this->authorize();
        $rules = new CourseworkGradePolicy($rules);
        $reason = CourseworkGradePolicy::reason($reason);
        $intent = CourseworkGradePolicy::hash([$rules->facts, $reason]);
        return $this->transactions->run(function () use (
            $operation,
            $rules,
            $version,
            $reason,
            $token,
            $actor,
            $intent,
        ): array {
            $this->roles->lock();
            $counter = $this->state->current();
            $root = $this->restore($this->budget());
            if ($root->playhead() !== $counter) {
                throw new ConcurrentModificationException(
                    \Codefy\Framework\Helpers\trans(
                        "The grade-comparison policy source changed. Refresh it.",
                    ),
                );
            }
            $known = array_find(
                $root->records(),
                static fn(array $r): bool => $r["publication_id"] === $operation->value,
            );
            $revision = CourseworkGradePolicy::hash([$intent, $version]);
            $this->proofs->validate(
                $token,
                "grade-comparison-policy",
                "publish",
                new EntityId(GradeComparisonPolicy::ID),
                $actor,
                $operation,
                $revision,
                $known !== null,
            );
            if ($known !== null) {
                return $this->accepted($operation, $version, $actor, $intent, $known);
            }
            if ($version >= 2000) {
                throw new \Domain\Shared\Exception\ValidationException([
                    [
                        "field" => "policy",
                        "message" =>
                            "The policy publication history reached its bounded review allowance.",
                    ],
                ]);
            }
            if ($root->playhead() !== $version) {
                throw new ConcurrentModificationException(
                    \Codefy\Framework\Helpers\trans(
                        "The grade-comparison policy changed. Review again.",
                    ),
                );
            }
            $this->audit->record($actor, "gradebook.comparison_policy_published", $operation);
            $this->authorize($actor);
            $this->proofs->validate(
                $token,
                "grade-comparison-policy",
                "publish",
                new EntityId(GradeComparisonPolicy::ID),
                $actor,
                $operation,
                $revision,
            );
            $event = GradeComparisonPolicyWasPublished::occur(
                new GradeComparisonPolicyId(GradeComparisonPolicy::ID),
                [
                    "publication_id" => $operation->value,
                    "rules" => $rules->facts,
                    "intent" => $intent,
                ],
                ["__aggregate_type" => "grade_comparison_policy"],
            )->withPlayhead($version + 1);
            $this->history->append(
                $this->stream(),
                $operation,
                $version,
                new EventContext($actor, $this->clock->now(), $operation, reason: $reason),
                [$event],
            );
            $this->state->advance($version);
            $this->assertOperation($operation);
            $this->authorize($actor);
            $this->proofs->validate(
                $token,
                "grade-comparison-policy",
                "publish",
                new EntityId(GradeComparisonPolicy::ID),
                $actor,
                $operation,
                $revision,
            );
            return [
                "status" => "published",
                "publication_id" => $operation->value,
                "version" => $version + 1,
            ];
        });
    }

    /**
     * The result a confirmed publication returned, read under the publish's own checks; records nothing.
     *
     * @return array{status: string, publication_id: string, version: int}
     */
    public function published(
        EntityId $operation,
        array $rules,
        int $version,
        #[\SensitiveParameter] string $reason,
        #[\SensitiveParameter] string $token,
    ): array {
        $actor = $this->authorize();
        $rules = new CourseworkGradePolicy($rules);
        $reason = CourseworkGradePolicy::reason($reason);
        $intent = CourseworkGradePolicy::hash([$rules->facts, $reason]);
        return $this->transactions->run(function () use ($operation, $version, $token, $actor, $intent): array {
            $this->roles->lock();
            $counter = $this->state->current();
            $root = $this->restore($this->budget());
            if ($root->playhead() !== $counter) {
                throw new ConcurrentModificationException(
                    \Codefy\Framework\Helpers\trans(
                        "The grade-comparison policy source changed. Refresh it.",
                    ),
                );
            }
            $known = array_find(
                $root->records(),
                static fn(array $r): bool => $r["publication_id"] === $operation->value,
            );
            if ($known === null) {
                throw new RecordNotFoundException(
                    \Codefy\Framework\Helpers\trans('This grade-comparison policy was not published. Review it again.'),
                );
            }
            $this->proofs->validate(
                $token,
                "grade-comparison-policy",
                "publish",
                new EntityId(GradeComparisonPolicy::ID),
                $actor,
                $operation,
                CourseworkGradePolicy::hash([$intent, $version]),
                true,
            );
            return $this->accepted($operation, $version, $actor, $intent, $known);
        });
    }

    /**
     * An accepted publication may only be replayed by the same manager with the same rules and reason.
     *
     * @param array<string,mixed> $known
     * @return array{status: string, publication_id: string, version: int}
     */
    private function accepted(EntityId $operation, int $version, EntityId $actor, string $intent, array $known): array
    {
        if (
            $known["actor_id"] !== $actor->value ||
            $known["intent"] !== $intent ||
            $known["version"] !== $version + 1
        ) {
            throw new AccessDeniedException();
        }
        $this->assertOperation($operation);
        $this->authorize($actor);
        return [
            "status" => "published",
            "publication_id" => $operation->value,
            "version" => $known["version"],
        ];
    }

    /** @return array<string,mixed> */
    public function receipt(EntityId $publication): array
    {
        $actor = $this->authorize();
        return $this->transactions->run(function () use ($publication, $actor): array {
            $this->roles->lock();
            $this->authorize($actor);
            $root = $this->restore($this->budget(), $publication);
            if ($root->playhead() !== $this->state->current()) {
                throw new ConcurrentModificationException(
                    \Codefy\Framework\Helpers\trans('The grade-comparison policy source changed. Refresh it.'),
                );
            }
            $entry = array_find(
                $root->records(),
                static fn(array $record): bool => $record['publication_id'] === $publication->value,
            );
            if ($entry === null || $entry['actor_id'] !== $actor->value) {
                throw new RecordNotFoundException();
            }
            $current = $this->describe($root);
            $head = $this->history->latest($this->stream());
            if (
                $head?->operation?->value !== $current['publication_id']
                || $head?->event->playhead() !== $current['version']
            ) {
                throw new CorruptHistoryException();
            }
            $this->audit->record($actor, 'gradebook.comparison_policy_receipt_read', $publication);
            $this->authorize($actor);
            $this->assertOperation($publication);
            if ($current['publication_id'] !== $publication->value) {
                $this->assertOperation(new EntityId($current['publication_id']));
            }
            if (
                $current['version'] !== $this->state->current()
                || $head->hash !== $this->history->latest($this->stream())?->hash
            ) {
                throw new ConcurrentModificationException(
                    \Codefy\Framework\Helpers\trans('The grade-comparison policy source changed. Refresh it.'),
                );
            }
            $this->authorize($actor);

            return [
                'status' => 'published',
                'publication_id' => $publication->value,
                'version' => $entry['version'],
                'rules' => $entry['rules'],
                'current' => $current,
            ];
        });
    }

    private function assertOperation(EntityId $publication): void
    {
        if ($this->history->verifyOperation($publication) !== 1) {
            throw new CorruptHistoryException();
        }
    }

    private function restore(
        HistoryReadBudget $budget,
        ?EntityId $publication = null,
    ): GradeComparisonPolicy {
        $root = GradeComparisonPolicy::root(new GradeComparisonPolicyId(GradeComparisonPolicy::ID));
        $cursor = null;
        do {
            $page = $budget->page($this->history, $this->stream(), $cursor);
            foreach ($page->events as $stored) {
                $root->accept($stored);
                if (
                    $publication !== null && $stored->event->payload()['publication_id'] === $publication->value
                    && $stored->operation?->value !== $publication->value
                ) {
                    throw new CorruptHistoryException();
                }
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        if ($root->playhead() !== $page->throughVersion) {
            throw new CorruptHistoryException();
        }
        return $root;
    }
    private function authorize(?EntityId $expected = null): EntityId
    {
        $actor = $this->access->requirePermission(self::PERMISSION);
        if (
            $this->access->requirePermission("sis:gradebook:manage")->value !== $actor->value ||
            ($expected !== null && $actor->value !== $expected->value)
        ) {
            throw new AccessDeniedException();
        }
        return $actor;
    }
    private function stream(): StreamReference
    {
        return new StreamReference(
            new GradeComparisonPolicyId(GradeComparisonPolicy::ID),
            "grade_comparison_policy",
        );
    }
    private function budget(): HistoryReadBudget
    {
        return new HistoryReadBudget(maximumBytes: 4_194_304, maximumMilliseconds: 5000);
    }
}
