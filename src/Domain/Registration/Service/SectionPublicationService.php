<?php

declare(strict_types=1);

namespace Domain\Registration\Service;

use Domain\Audit\Repository\AuditTrail;
use Domain\Catalog\Repository\CatalogRevisionRepository;
use Domain\Catalog\Repository\CatalogWorkflowRepository;
use Domain\Catalog\Service\CoursePublicationService;
use Domain\Catalog\ValueObject\PublishedCourseDefinition;
use Domain\Communications\Service\MessageCipher;
use Domain\Registration\Event\SectionDefinitionWasPublished;
use Domain\Registration\Repository\SectionCourseBindingRepository;
use Domain\Registration\Repository\SectionVersionRepository;
use Domain\Registration\ValueObject\PublishedSectionDefinition;
use Domain\Registration\SectionPublication;
use Domain\Registration\ValueObject\SectionDefinitionV1;
use Domain\Registration\ValueObject\SectionClassifications;
use Domain\Registration\Repository\SectionClassificationRepository;
use Domain\Registration\ValueObject\SectionPublicationId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use DomainException;
use InvalidArgumentException;
use Throwable;

use function Codefy\Framework\Helpers\trans;

final readonly class SectionPublicationService
{
    public function __construct(
        private CatalogRevisionRepository $catalog,
        private CatalogWorkflowRepository $relationships,
        private SectionCourseBindingRepository $bindings,
        private CoursePublicationService $courses,
        private HistoricalEventStore $history,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private MessageCipher $cipher,
        private Clock $clock,
        private SectionVersionRepository $versions,
        private SectionClassificationRepository $classifications,
        private SectionContactHoursService $contactHours,
        private \Domain\Registration\Repository\SectionProgramPolicyRepository $programPolicies,
        private \Domain\Registration\Repository\EnrollmentHistoryRepository $enrollments,
    ) {
    }

    /** Minimized saved setup. No replay, publication, roster, fees or faculty identity disclosure.
     * @return array{draft:array<string,mixed>,revision:string}
     */
    public function assistanceSnapshot(EntityId $section): array
    {
        $actor = $this->access->requirePermission("sis:catalog:manage");
        return $this->transactions->run(function () use (
            $section,
            $actor,
        ): array {
            [$row, $term] = $this->lock($section);
            $this->authorize($actor);
            $bound = $this->bindings->bound($section);
            $definition = $bound?->definition;
            $draft = [
                "section_code" => $row["code"],
                "capacity" => (int) $row["capacity"],
                "delivery_mode" => $row["delivery_mode"],
                "teaching_assignment_present" =>
                    $row["faculty_user_id"] !== null,
                "term" => [
                    "code" => $term["code"],
                    "starts_on" => $term["starts_on"],
                    "ends_on" => $term["ends_on"],
                ],
                "retained_course" =>
                    $definition === null
                        ? null
                        : [
                            "code" => $definition->code,
                            "title" => $definition->title,
                            "credits_milli" => $definition->creditsMilli,
                            "transcript_title" =>
                                $definition->text->transcriptTitle,
                            "description" => $definition->text->description,
                            "prerequisite_count" => count(
                                $definition->prerequisites,
                            ),
                        ],
            ];
            $this->authorize($actor);
            return [
                "draft" => $draft,
                "revision" => $this->fingerprint([
                    $row,
                    $term,
                    $bound?->describe(),
                ]),
            ];
        });
    }

    /** @return array<string, mixed> */
    public function setup(EntityId $section): array
    {
        $actor = $this->access->requirePermission("sis:catalog:manage");
        $row = $this->catalog->get("sections", $section);
        $term = $this->catalog->get(
            "terms",
            new EntityId((string) $row["term_id"]),
        );
        $projection = $this->versions->latest($section);
        $bound = $this->bindings->bound($section);
        $this->authorize($actor);
        return [
            "section" => $row,
            "classifications" => $this->classifications
                ->current($section)
                ->describe(),
            "term" => $term,
            "course_definition" => $bound?->describe(),
            "latest" => $projection["latest"]?->describe(),
            "publication_status" => $projection["status"],
            "faculty_label" => $this->facultyLabel($row),
            "selected_offering" => $this->versions
                ->selected($section)
                ?->describe(),
            "has_student_records" => $this->bindings->hasStudentRecords(
                $section,
            ),
        ];
    }

    /** @return array<string, mixed> */
    public function review(
        EntityId $section,
        string $startsOn,
        string $endsOn,
        #[\SensitiveParameter] string $reason,
        ?EntityId $causation = null,
    ): array {
        $actor = $this->access->requirePermission("sis:catalog:manage");
        $this->validateInput($startsOn, $endsOn, $reason, $actor, $section);
        return $this->transactions->run(function () use (
            $section,
            $startsOn,
            $endsOn,
            $reason,
            $actor,
            $causation,
        ): array {
            [$row, $term] = $this->lock($section);
            $this->authorize($actor);
            $course =
                $this->verifiedCourse($section) ??
                throw new DomainException(
                    "Retain a course definition for this section before publishing its details.",
                );
            [$root] = $this->load($section);
            $definition = $this->definition(
                $row,
                $term,
                $course,
                $startsOn,
                $endsOn,
            );
            $latest = $root->latest();
            if ($latest !== null) {
                $this->sameOwnership($latest["definition"], $definition);
            }
            // Validate the protected reason before returning a review; the effective time is set on confirmation.
            new EventContext(
                $actor,
                $this->clock->now(),
                $section,
                reason: $reason,
            );
            $review = [
                "kind" => "section-publication-review.v1",
                "section_id" => $section->value,
                "actor_id" => $actor->value,
                "operation_id" => EntityId::generate()->value,
                "expected_version" => $root->playhead(),
                "previous_version_id" => $latest["version_id"] ?? null,
                "definition" => $definition,
                "classifications" => $row["classifications"],
                "source_hash" => $this->fingerprint([
                    $row,
                    $term,
                    $course,
                    $this->faculty($row),
                ]),
                "reason" => $reason,
                "causation_id" => $causation?->value,
                "expires_at" => $this->clock->now()->getTimestamp() + 1200,
            ];
            return $review + [
                "review_token" => $this->cipher->seal(
                    json_encode(
                        $review,
                        JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS,
                    ),
                ),
                "faculty_label" => $this->facultyLabel($row),
            ];
        });
    }

    /** @return array{operation_id: string, first_version: int, last_version: int, event_ids: list<string>} */
    public function publish(
        EntityId $section,
        #[\SensitiveParameter] string $token,
    ): array {
        $actor = $this->access->requirePermission("sis:catalog:manage");
        [$r, $operation] = $this->publicationReview($section, $token, $actor);
        return $this->transactions->run(function () use (
            $section,
            $actor,
            $operation,
            $r,
        ): array {
            [$row, $term] = $this->lock($section);
            $this->authorize($actor);
            [$root, $accepted] = $this->load($section, $operation);
            $payload = [
                "version_id" => $operation->value,
                "previous_version_id" => $r["previous_version_id"],
                "definition" => $r["definition"],
            ];
            if ($accepted !== null) {
                return $this->acceptedPublication($accepted, $operation, $actor, $r);
            }
            $course = $this->verifiedCourse($section);
            if (
                !isset($r["classifications"]) ||
                $this->fingerprint($r["classifications"]) !==
                    $this->fingerprint($row["classifications"]) ||
                $r["expires_at"] <= $this->clock->now()->getTimestamp() ||
                $root->playhead() !== $r["expected_version"] ||
                ($root->latest()["version_id"] ?? null) !==
                    $r["previous_version_id"] ||
                $course === null ||
                !hash_equals(
                    $r["source_hash"],
                    $this->fingerprint([
                        $row,
                        $term,
                        $course,
                        $this->faculty($row),
                    ]),
                ) ||
                $this->definition(
                    $row,
                    $term,
                    $course,
                    $r["definition"]["instruction_starts_on"],
                    $r["definition"]["instruction_ends_on"],
                ) !== $r["definition"]
            ) {
                throw new ConcurrentModificationException(
                    "The section or review changed. Review its details again.",
                );
            }
            if ($root->latest() !== null) {
                $this->sameOwnership(
                    $root->latest()["definition"],
                    $r["definition"],
                );
            }
            $event = SectionDefinitionWasPublished::occur(
                $this->stream($section)->aggregateId,
                $payload,
                [
                    "__aggregate_type" => "section_publication",
                    "offering_classifications" => $r["classifications"],
                ],
            )->withPlayhead($root->playhead() + 1);
            $receipt = $this->history->append(
                $this->stream($section),
                $operation,
                $root->playhead(),
                new EventContext(
                    $actor,
                    $this->clock->now(),
                    $operation,
                    causation: isset($r["causation_id"])
                        ? new EntityId($r["causation_id"])
                        : null,
                    reason: $r["reason"],
                ),
                [$event],
            );
            $this->versions->retain(
                new PublishedSectionDefinition(
                    $section,
                    $operation,
                    $receipt["last_version"],
                    new SectionDefinitionV1($r["definition"]),
                    SectionClassifications::fromArray($r["classifications"]),
                ),
            );
            $this->audit->record(
                $actor,
                "section.definition_published",
                $section,
            );
            $head = $this->history->latest($this->stream($section));
            if (
                $head?->event->playhead() !== $receipt['last_version'] ||
                $head->context->correlation?->value !== $operation->value
            ) {
                throw new ConcurrentModificationException(
                    trans('The published section changed before completion. Review it again.'),
                );
            }
            $this->assertOfferingCompletion(
                $section,
                new PublishedSectionDefinition(
                    $section,
                    $operation,
                    $receipt['last_version'],
                    new SectionDefinitionV1($r['definition']),
                    SectionClassifications::fromArray($r['classifications']),
                ),
                $actor,
                $r['source_hash'],
                $r['expires_at'],
            );
            return $receipt;
        });
    }

    /**
     * The publication this staff member already recorded under the reviewed proof. It repeats publish's
     * permission, proof, lock and replay checks and records nothing.
     *
     * @return array{operation_id: string, first_version: int, last_version: int, event_ids: list<string>}
     */
    public function published(EntityId $section, #[\SensitiveParameter] string $token): array
    {
        $actor = $this->access->requirePermission("sis:catalog:manage");
        [$r, $operation] = $this->publicationReview($section, $token, $actor);
        return $this->transactions->run(function () use ($section, $actor, $operation, $r): array {
            $this->lock($section);
            $this->authorize($actor);
            [, $accepted] = $this->load($section, $operation);
            if ($accepted === null) {
                throw new RecordNotFoundException(
                    trans('This section publication was not recorded. Review it again.'),
                );
            }
            return $this->acceptedPublication($accepted, $operation, $actor, $r);
        });
    }

    /**
     * Opens a publication review proof issued to this actor for this section.
     *
     * @return array{0: array<string,mixed>, 1: EntityId}
     */
    private function publicationReview(EntityId $section, #[\SensitiveParameter] string $token, EntityId $actor): array
    {
        try {
            if (strlen($token) > 32768) {
                throw new InvalidArgumentException();
            }
            $r = json_decode(
                $this->cipher->open($token),
                true,
                16,
                JSON_THROW_ON_ERROR,
            );
            if (
                !is_array($r) ||
                ($r["kind"] ?? null) !== "section-publication-review.v1" ||
                ($r["section_id"] ?? null) !== $section->value ||
                !is_string($r["actor_id"] ?? null) ||
                !is_string($r["operation_id"] ?? null) ||
                !is_int($r["expected_version"] ?? null) ||
                $r["expected_version"] < 0 ||
                !is_int($r["expires_at"] ?? null) ||
                !is_string($r["source_hash"] ?? null) ||
                !is_string($r["reason"] ?? null) ||
                !is_array($r["definition"] ?? null) ||
                !array_key_exists("previous_version_id", $r)
            ) {
                throw new InvalidArgumentException();
            }
            new SectionDefinitionV1($r["definition"]);
            $operation = new EntityId($r["operation_id"]);
        } catch (Throwable) {
            throw new InvalidArgumentException(
                "Review this section again before publishing.",
            );
        }
        if ($r["actor_id"] !== $actor->value) {
            throw new AccessDeniedException(
                "This section review belongs to another staff member.",
            );
        }
        return [$r, $operation];
    }

    /**
     * The replay of an accepted publication: the same payload, classifications, actor, reason and version.
     *
     * @param array<string,mixed> $r
     * @return array{operation_id: string, first_version: int, last_version: int, event_ids: list<string>}
     */
    private function acceptedPublication(StoredEvent $accepted, EntityId $operation, EntityId $actor, array $r): array
    {
        $payload = [
            "version_id" => $operation->value,
            "previous_version_id" => $r["previous_version_id"],
            "definition" => $r["definition"],
        ];
        if (
            $this->fingerprint($accepted->event->payload()) !==
                $this->fingerprint($payload) ||
            $this->fingerprint([
                $accepted->event->metaParam(
                    "offering_classifications",
                    null,
                ),
            ]) !==
                $this->fingerprint([$r["classifications"] ?? null]) ||
            $accepted->context->actor?->value !== $actor->value ||
            $accepted->context->reason !== $r["reason"] ||
            $accepted->event->playhead() !== $r["expected_version"] + 1
        ) {
            throw new ConcurrentModificationException(
                "This publication operation was already used.",
            );
        }
        return [
            "operation_id" => $operation->value,
            "first_version" => $accepted->event->playhead(),
            "last_version" => $accepted->event->playhead(),
            "event_ids" => [(string) $accepted->event->eventId()],
        ];
    }

    /** Internal offering-plan preview. Reviewing creates no binding, publication or selection.
     * @return array<string, mixed>
     */
    public function plannedOffering(
        EntityId $section,
        ?PublishedCourseDefinition $course,
        bool $webRegistration,
        ?string $start = null,
        ?string $end = null,
        bool $requireEmpty = true,
    ): array {
        $actor = $this->access->requirePermission("sis:catalog:manage");
        return $this->transactions->run(function () use (
            $section,
            $course,
            $webRegistration,
            $start,
            $end,
            $actor,
            $requireEmpty,
        ): array {
            [$row, $term] = $this->lock($section);
            $this->authorize($actor);
            $bound = $this->verifiedCourse($section);
            [$root] = $this->load($section);
            $selected = SectionOfferingSelection::verify(
                $section,
                $this->versions,
                $this->history,
            );
            if ($requireEmpty && $this->bindings->hasStudentRecords($section)) {
                throw new ValidationException([
                    [
                        "field" => "sections",
                        "message" =>
                            "Offering-plan activation requires empty drafts. " .
                            "Review existing student records separately.",
                    ],
                ]);
            }
            $latest = $root->latest();
            $start ??=
                $selected?->definition->data["instruction_starts_on"] ??
                ($latest["definition"]["instruction_starts_on"] ??
                    (string) $term["starts_on"]);
            $end ??=
                $selected?->definition->data["instruction_ends_on"] ??
                ($latest["definition"]["instruction_ends_on"] ??
                    (string) $term["ends_on"]);
            $this->validateDates($start, $end);
            if (
                $bound !== null &&
                $course !== null &&
                $bound !== $course->describe()
            ) {
                throw new CorruptHistoryException();
            }
            $proposedRow = $row;
            $proposedRow["web_registration"] = (int) $webRegistration;
            $definition =
                $course === null
                    ? null
                    : $this->definition(
                        $proposedRow,
                        $term,
                        $course->describe(),
                        $start,
                        $end,
                        $selected === null || array_key_exists("web_registration", $selected->definition->data),
                        $selected === null || array_key_exists("minimum_enrollment", $selected->definition->data),
                        $selected === null || array_key_exists("contact_hours", $selected->definition->data),
                        $selected?->definition->data ?? [],
                        recordCredits: $selected === null
                            || array_key_exists("credits_milli", $selected->definition->data),
                        recordContinuingEducation: $selected === null
                            || array_key_exists("continuing_education", $selected->definition->data),
                        recordPrograms: $selected === null || array_key_exists(
                            "eligible_program_ids",
                            $selected->definition->data,
                        ),
                        recordCampus: $selected === null
                            || array_key_exists("require_program_campus", $selected->definition->data),
                    );
            if (
                $course !== null &&
                $course->courseId->value !== $row["course_id"]
            ) {
                throw new CorruptHistoryException();
            }
            if ($latest !== null && $definition !== null) {
                $this->sameOwnership($latest["definition"], $definition);
            }
            if (
                $selected !== null &&
                $definition !== null &&
                ($selected->definition->data !== $definition ||
                    !$this->matchingClassifications($selected, $row))
            ) {
                throw new ValidationException([
                    [
                        "field" => "sections",
                        "message" =>
                            "An offering selection already exists with different details. " .
                            "Review its amendment before activation.",
                    ],
                ]);
            }
            return [
                "instruction_starts_on" => $start,
                "instruction_ends_on" => $end,
                "section_definition" => $definition,
                "classifications" => $row["classifications"],
                "expected_publication_position" => $root->playhead(),
                "selected_offering" => $selected?->describe(),
                "expected_selection_position" => $this->versions->selectionPosition(
                    $section,
                ),
                "faculty_person_id" =>
                    $this->faculty($row)["person_id"] ?? null,
            ];
        });
    }

    /** Internal preparation for an explicit version-selection command, never an automatic "latest" choice.
     * Existing publications are verified from actual events before their reference cache is populated.
     */
    public function cacheVersion(
        EntityId $section,
        EntityId $publication,
    ): PublishedSectionDefinition {
        $actor = $this->access->requirePermission("sis:catalog:manage");
        return $this->transactions->run(function () use (
            $section,
            $publication,
            $actor,
        ) {
            $this->lock($section);
            $this->authorize($actor);
            [, $accepted] = $this->load($section, $publication);
            if ($accepted === null) {
                throw new \Domain\Shared\Exception\RecordNotFoundException(
                    "Published section definition not found.",
                );
            }
            $definition = new PublishedSectionDefinition(
                $section,
                $publication,
                $accepted->event->playhead(),
                new SectionDefinitionV1(
                    $accepted->event->payload()["definition"],
                ),
                $this->recordedClassifications($accepted),
            );
            $this->versions->retain($definition);
            return $definition;
        });
    }

    /** @return array<string, mixed> */
    public function reviewSelection(
        EntityId $section,
        EntityId $publication,
        #[\SensitiveParameter] string $reason,
        ?EntityId $causation = null,
    ): array {
        $actor = $this->access->requirePermission("sis:catalog:manage");
        return $this->transactions->run(function () use (
            $section,
            $publication,
            $reason,
            $actor,
            $causation,
        ): array {
            [$row, $term] = $this->lock($section);
            $this->authorize($actor);
            $this->canSelect($section);
            $definition = $this->publicationFromHistory($section, $publication);
            $d = $definition->definition->data;
            $this->validateInput(
                $d["instruction_starts_on"],
                $d["instruction_ends_on"],
                $reason,
                $actor,
                $section,
            );
            $course =
                $this->verifiedCourse($section) ??
                throw new CorruptHistoryException();
            if (
                $this->fingerprint(
                    $this->definition(
                        $row,
                        $term,
                        $course,
                        $d["instruction_starts_on"],
                        $d["instruction_ends_on"],
                        array_key_exists("web_registration", $d),
                        array_key_exists("minimum_enrollment", $d),
                        array_key_exists("contact_hours", $d),
                        recordCredits: array_key_exists("credits_milli", $d),
                        recordContinuingEducation: array_key_exists("continuing_education", $d),
                        recordPrograms: array_key_exists("eligible_program_ids", $d),
                        recordCampus: array_key_exists("require_program_campus", $d),
                    ),
                ) !== $this->fingerprint($d) ||
                !$this->matchingClassifications($definition, $row)
            ) {
                throw new ConcurrentModificationException(
                    "Publish the current section details before selecting them.",
                );
            }
            $r = [
                "kind" => "section-offering-selection.v1",
                "section_id" => $section->value,
                "publication_id" => $publication->value,
                "actor_id" => $actor->value,
                "operation_id" => EntityId::generate()->value,
                "definition_hash" => $definition->fingerprint(),
                "source_hash" => $this->fingerprint([
                    $row,
                    $term,
                    $course,
                    $this->faculty($row),
                ]),
                "reason" => $reason,
                "causation_id" => $causation?->value,
                "expires_at" => $this->clock->now()->getTimestamp() + 1200,
            ];
            return $r + [
                "selected" => $definition->describe(),
                "faculty_label" => $this->facultyLabel($row),
                "review_token" => $this->cipher->seal(
                    json_encode($r, JSON_THROW_ON_ERROR),
                ),
            ];
        });
    }

    /** @return array{operation_id: string, first_version: int, last_version: int, event_ids: list<string>} */
    public function select(
        EntityId $section,
        #[\SensitiveParameter] string $token,
    ): array {
        $actor = $this->access->requirePermission("sis:catalog:manage");
        [$r, $operation, $publication] = $this->selectionReview($section, $token, $actor);
        return $this->transactions->run(function () use (
            $section,
            $publication,
            $operation,
            $actor,
            $r,
        ): array {
            [$row, $term] = $this->lock($section);
            $this->authorize($actor);
            $stream = SectionOfferingSelection::stream($section);
            $page = $this->history->page($stream, null, 2);
            $payload = [
                "publication_id" => $publication->value,
                "definition_hash" => $r["definition_hash"],
            ];
            if ($page->events !== []) {
                return $this->acceptedSelection($section, $page->events[0], $operation, $actor, $r, $payload);
            }
            $this->canSelect($section);
            $course = $this->verifiedCourse($section);
            if (
                $r["expires_at"] <= $this->clock->now()->getTimestamp() ||
                $course === null ||
                !hash_equals(
                    $r["source_hash"],
                    $this->fingerprint([
                        $row,
                        $term,
                        $course,
                        $this->faculty($row),
                    ]),
                )
            ) {
                throw new ConcurrentModificationException(
                    "The section or review changed. Review the offering again.",
                );
            }
            $definition = $this->publicationFromHistory($section, $publication);
            if (
                !hash_equals($r["definition_hash"], $definition->fingerprint())
            ) {
                throw new CorruptHistoryException();
            }
            $this->assertOfferingValues($section, $definition);
            $sequence = $this->enrollments->maximumSequence($section);
            $event = \Domain\Registration\Event\SectionOfferingVersionWasSelected::occur(
                $stream->aggregateId,
                $payload,
                ["__aggregate_type" => "section_offering_binding"],
            )->withPlayhead(1);
            $receipt = $this->history->append(
                $stream,
                $operation,
                0,
                new EventContext(
                    $actor,
                    $this->clock->now(),
                    $operation,
                    causation: isset($r["causation_id"])
                        ? new EntityId($r["causation_id"])
                        : null,
                    reason: $r["reason"],
                ),
                [$event],
            );
            $this->versions->select($definition);
            $this->audit->record(
                $actor,
                "section.offering_version_selected",
                $section,
            );
            $current = SectionOfferingSelection::verify($section, $this->versions, $this->history);
            if (
                $current?->publication->value !== $publication->value ||
                $this->versions->selectionPosition($section) !== 1 ||
                $this->enrollments->maximumSequence($section) !== $sequence ||
                $this->bindings->hasStudentRecords($section)
            ) {
                throw new ConcurrentModificationException(
                    trans('The offering or student records changed. Review the selection again.'),
                );
            }
            $this->assertOfferingCompletion($section, $definition, $actor, $r['source_hash'], $r['expires_at']);
            return $receipt;
        });
    }

    /**
     * The offering selection this staff member already recorded under the reviewed proof. It repeats
     * select's permission, proof, lock and replay checks and records nothing.
     *
     * @return array{operation_id: string, first_version: int, last_version: int, event_ids: list<string>}
     */
    public function selected(EntityId $section, #[\SensitiveParameter] string $token): array
    {
        $actor = $this->access->requirePermission("sis:catalog:manage");
        [$r, $operation, $publication] = $this->selectionReview($section, $token, $actor);
        return $this->transactions->run(function () use ($section, $publication, $operation, $actor, $r): array {
            $this->lock($section);
            $this->authorize($actor);
            $page = $this->history->page(SectionOfferingSelection::stream($section), null, 2);
            if ($page->events === []) {
                throw new RecordNotFoundException(
                    trans('This offering selection was not recorded. Review it again.'),
                );
            }
            return $this->acceptedSelection($section, $page->events[0], $operation, $actor, $r, [
                "publication_id" => $publication->value,
                "definition_hash" => $r["definition_hash"],
            ]);
        });
    }

    /**
     * Opens an offering selection proof issued to this actor for this section.
     *
     * @return array{0: array<string,mixed>, 1: EntityId, 2: EntityId}
     */
    private function selectionReview(EntityId $section, #[\SensitiveParameter] string $token, EntityId $actor): array
    {
        try {
            if (strlen($token) > 32768) {
                throw new InvalidArgumentException();
            }
            $r = json_decode(
                $this->cipher->open($token),
                true,
                8,
                JSON_THROW_ON_ERROR,
            );
            if (
                !is_array($r) ||
                ($r["kind"] ?? null) !== "section-offering-selection.v1" ||
                ($r["section_id"] ?? null) !== $section->value ||
                !is_int($r["expires_at"] ?? null) ||
                !is_string($r["reason"] ?? null) ||
                !is_string($r["definition_hash"] ?? null) ||
                !is_string($r["source_hash"] ?? null) ||
                !is_string($r["actor_id"] ?? null)
            ) {
                throw new InvalidArgumentException();
            }
            $operation = new EntityId($r["operation_id"]);
            $publication = new EntityId($r["publication_id"]);
        } catch (Throwable) {
            throw new InvalidArgumentException(
                "Review this offering selection again.",
            );
        }
        if ($r["actor_id"] !== $actor->value) {
            throw new AccessDeniedException(
                "This offering review belongs to another staff member.",
            );
        }
        return [$r, $operation, $publication];
    }

    /**
     * The replay of an accepted selection: the same operation, actor, reason and selected publication.
     *
     * @param array<string,mixed> $r
     * @param array<string,mixed> $payload
     * @return array{operation_id: string, first_version: int, last_version: int, event_ids: list<string>}
     */
    private function acceptedSelection(
        EntityId $section,
        StoredEvent $accepted,
        EntityId $operation,
        EntityId $actor,
        array $r,
        array $payload,
    ): array {
        SectionOfferingSelection::verify(
            $section,
            $this->versions,
            $this->history,
        );
        if (
            $accepted->context->correlation?->value !==
                $operation->value ||
            $accepted->context->actor?->value !== $actor->value ||
            $accepted->context->reason !== $r["reason"] ||
            $this->fingerprint($accepted->event->payload()) !==
                $this->fingerprint($payload)
        ) {
            throw new ConcurrentModificationException(
                "This section already has a selected offering version.",
            );
        }
        return [
            "operation_id" => $operation->value,
            "first_version" => 1,
            "last_version" => 1,
            "event_ids" => [(string) $accepted->event->eventId()],
        ];
    }

    /** Internal final source fence. The coordinating writer owns the transaction and required audit. */
    public function assertOfferingCompletion(
        EntityId $section,
        PublishedSectionDefinition $definition,
        EntityId $actor,
        string $sourceHash,
        int $expiresAt,
    ): void {
        $this->authorize($actor);
        if ($expiresAt <= $this->clock->now()->getTimestamp()) {
            throw new ConcurrentModificationException(
                trans('The offering review expired before completion. Review it again.'),
            );
        }
        try {
            $current = $this->offeringContext($section, $definition->publication);
        } catch (ValidationException) {
            throw new ConcurrentModificationException(
                trans('The offering source changed before completion. Review it again.'),
            );
        }
        $cached = $this->versions->find($definition->publication);
        if (
            !hash_equals($sourceHash, $current['source_hash']) ||
            !hash_equals($definition->fingerprint(), $current['selected']->fingerprint()) ||
            $cached === null || !hash_equals($definition->fingerprint(), $cached->fingerprint())
        ) {
            throw new ConcurrentModificationException(
                trans('The offering source changed before completion. Review it again.'),
            );
        }
        $this->authorize($actor);
        if ($expiresAt <= $this->clock->now()->getTimestamp()) {
            throw new ConcurrentModificationException(
                trans('The offering review expired before completion. Review it again.'),
            );
        }
    }

    private function assertOfferingValues(EntityId $section, PublishedSectionDefinition $definition): void
    {
        $data = $definition->definition->data;
        if (
            ($data['eligible_program_ids'] ?? []) !== $this->programPolicies->current($section)->programIds
            || ($data['require_program_campus'] ?? false) !== $this->programPolicies->current($section)->requireCampus
        ) {
            throw new ConcurrentModificationException('Eligible programs changed. Review the offering again.');
        }
        $row = $this->catalog->get('sections', $section);
        $course = $this->bindings->bound($section);
        if ($course === null) {
            throw new CorruptHistoryException();
        }
        $ceu = \Domain\Registration\ValueObject\OfferingCeuChoice::stored($row['continuing_education'])
            ->resolve($course->definition->continuingEducation);
        if (($data['continuing_education'] ?? null) !== $ceu?->describe()) {
            throw new ConcurrentModificationException('Offered CEUs changed. Review the offering again.');
        }
        $credits = $row['offering_credits_milli'] === null ? $course->definition->creditsMilli
        : (int) $row['offering_credits_milli'];
        if (
            array_key_exists('credits_milli', $data) ? $data['credits_milli'] !== $credits
            : $row['offering_credits_milli'] !== null
        ) {
            throw new ConcurrentModificationException('Offering credits changed. Review the offering again.');
        }
        if (
            array_key_exists('contact_hours', $data) &&
            !\Domain\Registration\ValueObject\ContactHours::same(
                $this->contactHours->snapshot($section),
                $data['contact_hours'],
            )
        ) {
            throw new ConcurrentModificationException('Contact time or its policy changed. Review the offering again.');
        }
    }

    private function recordedClassifications(
        StoredEvent $stored,
    ): ?SectionClassifications {
        $data = $stored->event->metaParam("offering_classifications", null);
        return $data === null ? null : SectionClassifications::fromArray($data);
    }

    /** @param array<string,mixed> $row */
    private function matchingClassifications(
        PublishedSectionDefinition $definition,
        array $row,
    ): bool {
        $classes = SectionClassifications::fromArray($row["classifications"]);
        return $definition->matchesClassifications(
            $classes->instructionalMethod?->id,
            $classes->campus?->id,
            $classes->reportingGroup?->id,
        );
    }

    private function canSelect(EntityId $section): void
    {
        if (
            SectionOfferingSelection::verify(
                $section,
                $this->versions,
                $this->history,
            ) !== null ||
            $this->bindings->hasStudentRecords($section)
        ) {
            throw new DomainException(
                "Select an initial offering version only for an empty, unselected section.",
            );
        }
    }

    private function publicationFromHistory(
        EntityId $section,
        EntityId $publication,
    ): PublishedSectionDefinition {
        [, $accepted] = $this->load($section, $publication);
        if ($accepted === null) {
            throw new \Domain\Shared\Exception\RecordNotFoundException(
                "Published section definition not found.",
            );
        }
        return new PublishedSectionDefinition(
            $section,
            $publication,
            $accepted->event->playhead(),
            new SectionDefinitionV1($accepted->event->payload()["definition"]),
            $this->recordedClassifications($accepted),
        );
    }

    /** Internal command context for an explicitly chosen publication; no projection writes or selection changes.
     * @return array{selected: PublishedSectionDefinition, source_hash: string, faculty_label: string}
     */
    public function offeringContext(
        EntityId $section,
        EntityId $publication,
    ): array {
        $actor = $this->access->requirePermission("sis:catalog:manage");
        return $this->transactions->run(function () use (
            $section,
            $publication,
            $actor,
        ): array {
            [$row, $term] = $this->lock($section);
            $this->authorize($actor);
            $definition = $this->publicationFromHistory($section, $publication);
            $d = $definition->definition->data;
            $course =
                $this->verifiedCourse($section) ??
                throw new CorruptHistoryException();
            if (
                $this->fingerprint(
                    $this->definition(
                        $row,
                        $term,
                        $course,
                        $d["instruction_starts_on"],
                        $d["instruction_ends_on"],
                        array_key_exists("web_registration", $d),
                        array_key_exists("minimum_enrollment", $d),
                        array_key_exists("contact_hours", $d),
                        recordCredits: array_key_exists("credits_milli", $d),
                        recordContinuingEducation: array_key_exists("continuing_education", $d),
                        recordPrograms: array_key_exists("eligible_program_ids", $d),
                        recordCampus: array_key_exists("require_program_campus", $d),
                    ),
                ) !== $this->fingerprint($d) ||
                !$this->matchingClassifications($definition, $row)
            ) {
                throw new \Domain\Shared\Exception\ValidationException([
                    [
                        "field" => "version_id",
                        "message" =>
                            "Publish the current offering details, then choose that publication " .
                            "for future registrations.",
                    ],
                ]);
            }
            return [
                "selected" => $definition,
                "source_hash" => $this->fingerprint([
                    $row,
                    $term,
                    $course,
                    $this->faculty($row),
                ]),
                "faculty_label" => $this->facultyLabel($row),
            ];
        });
    }

    /** Curated publication pages omit protected reasons, actors and raw envelopes.
     * @return array<string, mixed>
     */
    public function versions(EntityId $section, ?string $cursor = null): array
    {
        $this->access->requirePermission("sis:catalog:manage");
        $this->catalog->get("sections", $section);
        $page = $this->history->page($this->stream($section), $cursor, 20);
        $items = [];
        foreach ($page->events as $stored) {
            if (!($stored->event instanceof SectionDefinitionWasPublished)) {
                throw new CorruptHistoryException();
            }
            $items[] = [
                "version" => $stored->event->playhead(),
                "version_id" => $stored->event->payload()["version_id"],
                "definition" => $stored->event->payload()["definition"],
                "classifications" => $stored->event->metaParam(
                    "offering_classifications",
                    null,
                ),
                "effective_at" => $stored->context->describe()["effective_at"],
                "recorded_at" => $stored->recordedAt->format(DATE_ATOM),
            ];
        }
        return [
            "items" => $items,
            "next_cursor" => $page->nextCursor,
            "through_version" => $page->throughVersion,
        ];
    }

    /** @return array{SectionPublication, ?StoredEvent} */
    private function load(EntityId $section, ?EntityId $operation = null): array
    {
        $root = SectionPublication::root($this->stream($section)->aggregateId);
        $accepted = null;
        $cursor = null;
        $budget = new HistoryReadBudget(maximumEvents: 2000, maximumBytes: 4_194_304, maximumMilliseconds: 5000);
        do {
            $page = $budget->page($this->history, $this->stream($section), $cursor);
            foreach ($page->events as $stored) {
                $root->acceptHistorical($stored->event);
                if (
                    $operation !== null &&
                    $stored->event->payload()["version_id"] ===
                        $operation->value
                ) {
                    if (
                        $accepted !== null ||
                        $stored->context->correlation?->value !==
                            $operation->value
                    ) {
                        throw new CorruptHistoryException();
                    }
                    $accepted = $stored;
                }
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        return [$root, $accepted];
    }

    /** @return array{array<string, mixed>, array<string, mixed>} */
    private function lock(EntityId $section): array
    {
        $this->catalog->lock("sections", $section);
        $row = $this->catalog->get("sections", $section);
        $this->catalog->lock(
            "courses",
            new EntityId((string) $row["course_id"]),
        );
        $this->catalog->lock("terms", new EntityId((string) $row["term_id"]));
        $this->programPolicies->lockReferences($section);
        $row['eligible_program_ids'] = $this->programPolicies->current($section)->programIds;
        $row['require_program_campus'] = $this->programPolicies->current($section)->requireCampus;
        $this->classifications->lockReferences($section);
        $row["classifications"] = $this->classifications
            ->current($section)
            ->describe();
        return [
            $row,
            $this->catalog->get(
                "terms",
                new EntityId((string) $row["term_id"]),
            ),
        ];
    }

    private function authorize(EntityId $actor): void
    {
        if (
            $this->access->requirePermission("sis:catalog:manage")->value !==
            $actor->value
        ) {
            throw new AccessDeniedException("Access denied.");
        }
    }

    private function validateInput(
        string $start,
        string $end,
        #[\SensitiveParameter] string $reason,
        EntityId $actor,
        EntityId $section,
    ): void {
        $this->validateDates($start, $end);
        try {
            if (mb_strlen($reason) > 1000) {
                throw new InvalidArgumentException();
            }
            new EventContext(
                $actor,
                $this->clock->now(),
                $section,
                reason: $reason,
            );
        } catch (InvalidArgumentException) {
            throw new ValidationException([
                [
                    "field" => "reason",
                    "message" =>
                        "Enter a reason of up to 1000 characters, without unsupported control characters.",
                ],
            ]);
        }
    }

    private function validateDates(string $start, string $end): void
    {
        $dates = [
            "instruction_starts_on" => $start,
            "instruction_ends_on" => $end,
        ];
        foreach ($dates as $field => $value) {
            try {
                SectionDefinitionV1::assertDate($value);
            } catch (InvalidArgumentException) {
                throw new ValidationException([
                    [
                        "field" => $field,
                        "message" => "Choose a valid calendar date.",
                    ],
                ]);
            }
        }
        if ($end < $start) {
            throw new ValidationException([
                [
                    "field" => "instruction_ends_on",
                    "message" =>
                        "Instruction must end on or after its start date.",
                ],
            ]);
        }
    }

    /** @param array<string, scalar|null> $row */
    private function facultyLabel(array $row): string
    {
        return $this->faculty($row)["name"] ?? "Not assigned";
    }

    /** @param array<string, scalar|null> $row
     * @return array{id: string, name: string, person_id: string}|null
     */
    private function faculty(array $row): ?array
    {
        return $row["faculty_user_id"] === null
        ? null
        : $this->relationships->faculty(
            new EntityId((string) $row["faculty_user_id"]),
        );
    }

    /** @return array<string, mixed>|null */
    private function verifiedCourse(EntityId $section): ?array
    {
        $bound = $this->bindings->bound($section);
        $page = $this->history->page(
            new StreamReference(
                new \Domain\Registration\ValueObject\SectionCourseBindingId(
                    $section->value,
                ),
                "section_course_binding",
            ),
            null,
            2,
        );
        if ($bound === null) {
            if ($page->throughVersion !== 0 || $page->events !== []) {
                throw new CorruptHistoryException();
            }
            return null;
        }
        if (
            $page->throughVersion !== 1 ||
            count($page->events) !== 1 ||
            $page->nextCursor !== null ||
            !(
                $page->events[0]->event instanceof
                \Domain\Registration\Event\SectionCourseVersionWasBound
            ) ||
            $page->events[0]->event->payload() !== [
                "course_id" => $bound->courseId->value,
                "course_version_id" => $bound->versionId->value,
            ]
        ) {
            throw new CorruptHistoryException();
        }
        $published = $this->courses
            ->publishedDefinition($bound->courseId, $bound->versionId)
            ->describe();
        if ($published !== $bound->describe()) {
            throw new CorruptHistoryException();
        }
        return $published;
    }

    /** @param array<string, scalar|null> $row
     * @param array<string, scalar|null> $term
     * @param array<string, mixed> $course
     * @return array<string, mixed>
     */
    private function definition(
        array $row,
        array $term,
        array $course,
        string $start,
        string $end,
        bool $recordWeb = true,
        bool $recordMinimum = true,
        bool $recordContact = true,
        array $retainedContact = [],
        bool $recordCredits = true,
        bool $recordContinuingEducation = true,
        bool $recordPrograms = true,
        bool $recordCampus = true,
    ): array {
        $data = [
            "course_id" => $row["course_id"],
            "course_version_id" => $course["version_id"],
            "term_id" => $term["id"],
            "term_code" => $term["code"],
            "term_starts_on" => $term["starts_on"],
            "term_ends_on" => $term["ends_on"],
            "code" => $row["code"],
            "capacity" => (int) $row["capacity"],
            "faculty_user_id" => $row["faculty_user_id"],
            "faculty_person_id" => $this->faculty($row)["person_id"] ?? null,
            "delivery_mode" => $row["delivery_mode"],
            "fee_minor" => (int) $row["fee_minor"],
            "currency" => $row["currency"],
            "instruction_starts_on" => $start,
            "instruction_ends_on" => $end,
        ];
        if (isset($row['auditing'])) {
            $data['auditing'] = \Domain\Registration\ValueObject\CourseAuditing::stored($row['auditing'])->facts();
        }
        // Team teaching: recorded only when present, so a section without additional instructors publishes the
        // same definition as before.
        $additional = array_values(array_filter(
            $this->relationships->additionalInstructors(new EntityId((string) $row['id'])),
            static fn(array $entry): bool => $entry['user_id'] !== $row['faculty_user_id'],
        ));
        usort($additional, static fn(array $a, array $b): int => strcmp($a['user_id'], $b['user_id']));
        if ($additional !== []) {
            $data['additional_instructors'] = $additional;
        }
        if ($recordWeb) {
            $data['web_registration'] = (bool) $row['web_registration'];
        }
        if ($recordMinimum) {
            $data['minimum_enrollment'] = (int) ($row['minimum_enrollment'] ?? 0);
        }
        if ($recordCredits) {
            $default = $course['definition']['credits_milli'];
            $policy = isset($course['definition']['credit_policy'])
            ? \Domain\Catalog\ValueObject\CreditPolicy::fromArray($course['definition']['credit_policy'])
            : \Domain\Catalog\ValueObject\CreditPolicy::fixed($default);
            $credits = $row['offering_credits_milli'] === null ? $default : (int) $row['offering_credits_milli'];
            $policy->requireChoice($credits);
            $data['credits_milli'] = $credits;
            if ((bool) ($row['student_selectable_credits'] ?? false)) {
                if ($policy->minimumMilli === $policy->maximumMilli) {
                    throw new \Domain\Shared\Exception\ValidationException([['field' => 'student_selectable',
                        'message' => \Codefy\Framework\Helpers\trans(
                            'A student-selectable offering requires a retained variable-credit course policy.'
                        )]]);
                }
                $data['student_selectable_credits'] = true;
            }
        } elseif ($row['offering_credits_milli'] !== null || (bool) ($row['student_selectable_credits'] ?? false)) {
            throw new ConcurrentModificationException(
                'Publish the chosen offering credits before selecting this version.',
            );
        }
        $ceu = \Domain\Registration\ValueObject\OfferingCeuChoice::stored($row['continuing_education'])
            ->resolve(isset($course['definition']['continuing_education'])
                ? \Domain\Catalog\ValueObject\ContinuingEducationUnits::fromArray(
                    $course['definition']['continuing_education'],
                ) : null);
        if ($recordContinuingEducation && $ceu !== null) {
            $data['continuing_education'] = $ceu->describe();
        } elseif (!$recordContinuingEducation && $ceu !== null) {
            throw new ConcurrentModificationException('Publish the chosen CEUs before selecting this offering.');
        }
        if ($recordContact) {
            $data['contact_hours'] = array_key_exists('contact_hours', $retainedContact)
            ? $retainedContact['contact_hours']
            : $this->contactHours->snapshot(new EntityId($row['id']));
        }
        $programs = $row['eligible_program_ids']
        ?? $this->programPolicies->current(new EntityId($row['id']))->programIds;
        if ($recordPrograms) {
            $data['eligible_program_ids'] = $programs;
        } elseif ($programs !== []) {
            throw new ConcurrentModificationException(
                \Codefy\Framework\Helpers\trans('Publish the eligible programs before selecting this offering.'),
            );
        }
        $requiredCampus = $row['require_program_campus']
        ?? $this->programPolicies->current(new EntityId($row['id']))->requireCampus;
        if ($recordCampus) {
            $data['require_program_campus'] = $requiredCampus;
        } elseif ($requiredCampus) {
            throw new ConcurrentModificationException(
                \Codefy\Framework\Helpers\trans('Publish the program campus rule before selecting this offering.')
            );
        }
        if ($requiredCampus && !isset($row['classifications']['campus']['id'])) {
            throw new \Domain\Shared\Exception\ValidationException([[
                'field' => 'require_program_campus',
                'message' => \Codefy\Framework\Helpers\trans(
                    'Assign a campus to this section before publishing its program campus rule.'
                ),
            ]]);
        }
        return new SectionDefinitionV1($data)->data;
    }

    /** @param array<string, mixed> $earlier
     * @param array<string, mixed> $next
     */
    private function sameOwnership(array $earlier, array $next): void
    {
        foreach (["course_id", "course_version_id", "term_id"] as $field) {
            if ($earlier[$field] !== $next[$field]) {
                throw new CorruptHistoryException();
            }
        }
    }

    /** Normalize portable scalar representations before hashing reviewed source context.
     * @param array<mixed> $values
     */
    private function fingerprint(array $values): string
    {
        $normalize = function (mixed $value) use (&$normalize): mixed {
            if (!is_array($value)) {
                return $value === null ? null : (string) $value;
            }
            ksort($value);
            return array_map($normalize, $value);
        };
        return hash(
            "sha256",
            json_encode($normalize($values), JSON_THROW_ON_ERROR),
        );
    }

    private function stream(EntityId $section): StreamReference
    {
        return new StreamReference(
            new SectionPublicationId($section->value),
            "section_publication",
        );
    }
}
