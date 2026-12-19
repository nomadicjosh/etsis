<?php

declare(strict_types=1);

namespace Domain\Catalog\Service;

use Domain\AcademicCalendar\Repository\AcademicCalendarRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Catalog\Enum\ClassificationKind;
use Domain\Catalog\Event\ProgramDefinitionWasPublished;
use Domain\Catalog\ProgramPublication;
use Domain\Catalog\Repository\CatalogRevisionRepository;
use Domain\Catalog\Repository\CatalogYearRepository;
use Domain\Catalog\Repository\ClassificationRepository;
use Domain\Catalog\Repository\ProgramDefinitionRepository;
use Domain\Catalog\ValueObject\ProgramClassifications;
use Domain\Catalog\ValueObject\ProgramDefinition;
use Domain\Catalog\ValueObject\ProgramPublicationId;
use Domain\Catalog\ValueObject\ProgramPublicationSchema;
use Domain\Communications\Service\MessageCipher;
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

use function Codefy\Framework\Helpers\trans;

final readonly class ProgramPublicationService
{
    public function __construct(
        private CatalogRevisionRepository $catalog,
        private ProgramDefinitionRepository $details,
        private ClassificationRepository $classifications,
        private CatalogYearRepository $cohorts,
        private AcademicCalendarRepository $calendar,
        private HistoricalEventStore $history,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private MessageCipher $cipher,
        private Clock $clock,
        private SpecializationPolicyService $specializations,
    ) {
    }

    /** Indexed draft read, without replay or write locks.
     * @return array<string, mixed>
     */
    public function draft(EntityId $program): array
    {
        $actor = $this->access->requirePermission("sis:catalog:manage");
        $definition = $this->definition($program)->describe();
        $this->authorize($actor);
        return ["id" => $program->value, "definition" => $definition, "revision" => $this->hash($definition)];
    }

    /** @param list<EntityId> $additionalCampuses
     * @param list<EntityId> $additionalDepartments
     * @return array<string, mixed> */
    public function save(
        EntityId $program,
        string $code,
        string $title,
        ?string $description,
        ?EntityId $department,
        ?EntityId $academicLevel,
        ?EntityId $award,
        string $revision,
        ?EntityId $school = null,
        ?EntityId $fieldOfStudy = null,
        ?EntityId $campus = null,
        array $additionalCampuses = [],
        array $additionalDepartments = [],
    ): array {
        $actor = $this->access->requirePermission("sis:catalog:manage");
        $additionalDepartments = \Domain\Catalog\ValueObject\AdditionalDepartments::ids(
            $additionalDepartments,
            $department,
        );
        if (
            !array_is_list($additionalCampuses) ||
            count($additionalCampuses) > 20 ||
            array_any($additionalCampuses, static fn(mixed $site): bool => !($site instanceof EntityId))
        ) {
            throw new ValidationException([
                [
                    "field" => "additional_campus_ids",
                    "message" => "Choose up to twenty additional program campuses.",
                ],
            ]);
        }
        $siteIds = array_map(static fn(EntityId $id): string => $id->value, $additionalCampuses);
        if (
            count(array_unique($siteIds)) !== count($siteIds) ||
            ($campus !== null && in_array($campus->value, $siteIds, true))
        ) {
            throw new ValidationException([
                [
                    "field" => "additional_campus_ids",
                    "message" => "Choose distinct additional campuses, separate from the primary campus.",
                ],
            ]);
        }
        $choices = [
            "department" => $department,
            "academic_level" => $academicLevel,
            "award" => $award,
            "school" => $school,
            "field_of_study" => $fieldOfStudy,
            "campus" => $campus,
        ];
        return $this->transactions->run(function () use (
            $program,
            $code,
            $title,
            $description,
            $choices,
            $additionalCampuses,
            $additionalDepartments,
            $revision,
            $actor,
        ): array {
            $this->catalog->lock("programs", $program);
            $this->lockChoices($program, [...array_values(array_filter($choices)), ...$additionalCampuses,
                ...$additionalDepartments]);
            $this->authorize($actor);
            $old = $this->definition($program)->describe();
            if (!hash_equals($this->hash($old), $revision)) {
                throw new ConcurrentModificationException("Reload the program details before saving.");
            }
            $values = [];
            $previousOwners = array_filter([
                $old['classifications']['department']['id'] ?? null,
                ...array_column($old['classifications']['additional_departments'], 'id'),
            ]);
            foreach ($choices as $kind => $id) {
                $row = $id === null ? null : $this->classifications->get($id);
                if (
                    $row !== null &&
                    ($row["kind"] !== $kind ||
                        (!$row["active"] && ($kind === 'department'
                            ? !in_array($id->value, $previousOwners, true)
                            : ($old["classifications"][$kind]["id"] ?? null) !== $id->value)))
                ) {
                    throw new ValidationException([
                        [
                            "field" => $kind . "_id",
                            "message" => "Choose an active definition from the matching category.",
                        ],
                    ]);
                }
                $values[$kind] =
                    $row === null ? null : array_intersect_key($row, array_flip(["id", "code", "title"]));
            }
            $values['department_school'] = $choices['department'] === null ? null
                : $this->classifications->get($choices['department'])['school'];
            $values['additional_departments'] = [];
            foreach ($additionalDepartments as $owner) {
                $row = $this->classifications->get($owner);
                if (
                    $row['kind'] !== 'department' || (!$row['active']
                    && !in_array($owner->value, $previousOwners, true))
                ) {
                    throw new ValidationException([['field' => 'additional_department_ids',
                        'message' => 'Choose active additional departments from the department library.']]);
                }
                $values['additional_departments'][] =
                    \Domain\Catalog\ValueObject\DepartmentDefinition::fromClassification($row)->data;
            }
            $values["additional_campuses"] = [];
            $previousSites = array_column($old["classifications"]["additional_campuses"], null, "id");
            foreach ($additionalCampuses as $site) {
                $row = $this->classifications->get($site);
                if ($row["kind"] !== "campus" || (!$row["active"] && !isset($previousSites[$site->value]))) {
                    throw new ValidationException([
                        [
                            "field" => "additional_campus_ids",
                            "message" => "Choose active additional campuses from the campus library.",
                        ],
                    ]);
                }
                $values["additional_campuses"][] = array_intersect_key(
                    $row,
                    array_flip(["id", "code", "title"]),
                );
            }
            $definition = new ProgramDefinition(
                strtoupper(trim($code)),
                trim($title),
                $description,
                ProgramClassifications::fromArray($values),
            );
            $this->catalog->save("programs", $program, [
                "code" => $definition->code,
                "title" => $definition->title,
            ]);
            $this->details->saveDraft(
                $program,
                $definition->description,
                $choices,
                $additionalCampuses,
                $additionalDepartments
            );
            $this->audit->record($actor, "program.details_saved", $program);
            $this->authorize($actor);
            foreach ($choices as $kind => $id) {
                if ($id === null) {
                    continue;
                }
                $row = $this->classifications->get($id);
                if (
                    $row["kind"] !== $kind ||
                    (!$row["active"] && ($kind === 'department'
                        ? !in_array($id->value, $previousOwners, true)
                        : ($old["classifications"][$kind]["id"] ?? null) !== $id->value))
                ) {
                    throw new ConcurrentModificationException(
                        "A program reference changed while saving. Reload the draft.",
                    );
                }
            }
            foreach ($additionalCampuses as $site) {
                $row = $this->classifications->get($site);
                if ($row["kind"] !== "campus" || (!$row["active"] && !isset($previousSites[$site->value]))) {
                    throw new ConcurrentModificationException(
                        "An offering site changed while saving. Reload the draft.",
                    );
                }
            }
            $saved = $this->draft($program);
            if ($this->hash($saved["definition"]) !== $this->hash($definition->describe())) {
                throw new ConcurrentModificationException(
                    "Program locations changed while saving. Reload the draft.",
                );
            }
            return $saved;
        });
    }

    /** @return array<string, mixed> */
    public function review(EntityId $program, EntityId $year, #[\SensitiveParameter] string $reason): array
    {
        $actor = $this->access->requirePermission("sis:catalog:manage");
        if (mb_strlen($reason) > 1000) {
            throw new InvalidArgumentException("Use a publication reason up to 1000 characters.");
        }
        return $this->transactions->run(function () use ($program, $year, $reason, $actor): array {
            $this->specializations->lockInstitution();
            $this->catalog->lock("programs", $program);
            $this->details->lockYear($year);
            $this->lockChoices($program);
            $this->authorize($actor);
            $definition = $this->definition($program)->describe();
            $context = $this->year($year);
            [$root, , $previous] = $this->load($program, $year);
            $this->assertCurrent($program, $year, $previous);
            $operation = EntityId::generate();
            new EventContext($actor, $this->clock->now(), $operation, reason: $reason);
            $this->authorize($actor);
            $review = [
                "kind" => "program-publication-review",
                "program_id" => $program->value,
                "operation_id" => $operation->value,
                "actor_id" => $actor->value,
                "expected_version" => $root->playhead(),
                "previous_version_id" => $root->versionId(),
                "academic_year_id" => $year->value,
                "academic_year_code" => $context["code"],
                "catalog_revision" => $this->cohorts->nextRevision($program, $year),
                "previous_catalog_id" => $this->details->current($program, $year)["id"] ?? null,
                "definition" => $definition,
                "specializations" => $this->specializations->snapshot($program)->data,
                "reason" => $reason,
                "expires_at" => $this->clock->now()->getTimestamp() + 1200,
            ];
            ProgramPublicationSchema::validate($this->payload($review));
            return $review + [
                "review_token" => $this->cipher->seal(json_encode($review, JSON_THROW_ON_ERROR)),
            ];
        });
    }

    /** @return array{operation_id:string, first_version:int, last_version:int, event_ids:list<string>} */
    public function publish(EntityId $program, #[\SensitiveParameter] string $token): array
    {
        $actor = $this->access->requirePermission("sis:catalog:manage");
        [$review, $operation, $payload, $year] = $this->reviewed($program, $actor, $token);
        return $this->transactions->run(function () use (
            $program,
            $year,
            $operation,
            $payload,
            $review,
            $actor,
        ): array {
            $this->specializations->lockInstitution();
            $this->catalog->lock("programs", $program);
            $this->details->lockYear($year);
            $this->authorize($actor);
            [$root, $accepted, $previous] = $this->load($program, $year, $operation);
            if ($accepted !== null) {
                return $this->accepted($accepted, $actor, $review, $payload, $operation);
            }
            $this->lockChoices($program);
            $this->assertCurrent($program, $year, $previous);
            if (
                $review["expires_at"] <= $this->clock->now()->getTimestamp() ||
                $root->playhead() !== $review["expected_version"] ||
                $root->versionId() !== $payload["previous_version_id"] ||
                $this->definition($program)->describe() !== $payload["definition"] ||
                $this->hash($this->specializations->snapshot($program)->data) !==
                    $this->hash($payload["specializations"]) ||
                $this->year($year)["code"] !== $payload["academic_year_code"] ||
                $this->cohorts->nextRevision($program, $year) !== $payload["catalog_revision"] ||
                ($this->details->current($program, $year)["id"] ?? null) !== $payload["previous_catalog_id"]
            ) {
                throw new ConcurrentModificationException(
                    "The program, academic year or publication choices changed. Review them again.",
                );
            }
            $this->authorize($actor);
            $event = ProgramDefinitionWasPublished::occur($this->stream($program)->aggregateId, $payload, [
                "__aggregate_type" => "program_publication",
                "schema_version" => 1,
            ])->withPlayhead($root->playhead() + 1);
            $receipt = $this->history->append(
                $this->stream($program),
                $operation,
                $root->playhead(),
                new EventContext($actor, $this->clock->now(), $operation, reason: $review["reason"]),
                [$event],
            );
            $definition = ProgramDefinition::fromArray($payload["definition"]);
            $this->cohorts->addRelease($operation, [
                "program_id" => $program->value,
                "year_id" => $year->value,
                "revision" => $payload["catalog_revision"],
                "published" => 0,
                "is_current" => 0,
                "program_code" => $definition->code,
                "program_title" => $definition->title,
            ]);
            $this->details->retain(
                $program,
                $operation,
                $payload["academic_year_code"],
                $receipt["last_version"],
                $definition,
                new \Domain\Catalog\ValueObject\ProgramSpecializationSnapshot($payload["specializations"]),
            );
            $this->cohorts->publishRelease($operation, $program);
            $this->audit->record($actor, "program.definition_published", $program);
            $this->authorize($actor);
            if (
                $review["expires_at"] <= $this->clock->now()->getTimestamp() ||
                $this->definition($program)->describe() !== $payload["definition"] ||
                $this->hash($this->specializations->snapshot($program)->data) !==
                    $this->hash($payload["specializations"]) ||
                $this->year($year)["code"] !== $payload["academic_year_code"]
            ) {
                throw new ConcurrentModificationException(
                    "Program details changed during publication. Review them again.",
                );
            }
            $head = $this->history->latest($this->stream($program));
            if ($head === null || $head->event->payload()["version_id"] !== $operation->value) {
                throw new CorruptHistoryException();
            }
            $this->assertCurrent($program, $year, $head);
            return $receipt;
        });
    }

    /**
     * The receipt of the publication this actor already recorded under the reviewed proof. It repeats
     * publish's permission, proof, lock and replay checks and records nothing.
     *
     * @return array{operation_id:string, first_version:int, last_version:int, event_ids:list<string>}
     */
    public function publication(EntityId $program, #[\SensitiveParameter] string $token): array
    {
        $actor = $this->access->requirePermission("sis:catalog:manage");
        [$review, $operation, $payload, $year] = $this->reviewed($program, $actor, $token);
        return $this->transactions->run(function () use (
            $program,
            $year,
            $operation,
            $payload,
            $review,
            $actor,
        ): array {
            $this->specializations->lockInstitution();
            $this->catalog->lock("programs", $program);
            $this->details->lockYear($year);
            $this->authorize($actor);
            [, $accepted] = $this->load($program, $year, $operation);
            if ($accepted === null) {
                throw new RecordNotFoundException(
                    trans('This program publication was not recorded. Review it again.'),
                );
            }
            return $this->accepted($accepted, $actor, $review, $payload, $operation);
        });
    }

    /**
     * Opens and checks a publication review issued to this actor for this program.
     *
     * @return array{0: array<string, mixed>, 1: EntityId, 2: array<string, mixed>, 3: EntityId}
     */
    private function reviewed(EntityId $program, EntityId $actor, #[\SensitiveParameter] string $token): array
    {
        try {
            if (strlen($token) > 131072) {
                throw new InvalidArgumentException();
            }
            $review = json_decode($this->cipher->open($token), true, 16, JSON_THROW_ON_ERROR);
            if (
                !is_array($review) ||
                ($review["kind"] ?? null) !== "program-publication-review" ||
                ($review["program_id"] ?? null) !== $program->value ||
                !is_string($review["actor_id"] ?? null) ||
                !is_string($review["operation_id"] ?? null) ||
                !is_int($review["expected_version"] ?? null) ||
                $review["expected_version"] < 0 ||
                !is_int($review["expires_at"] ?? null) ||
                !is_string($review["reason"] ?? null) ||
                array_key_exists("effective_at", $review)
            ) {
                throw new InvalidArgumentException();
            }
            $operation = new EntityId($review["operation_id"]);
            $payload = $this->payload($review);
            ProgramPublicationSchema::validate($payload);
            $year = new EntityId($payload["academic_year_id"]);
        } catch (Throwable) {
            throw new InvalidArgumentException("Review these program details again before publishing.");
        }
        if ($review["actor_id"] !== $actor->value) {
            throw new AccessDeniedException("This program review belongs to another staff member.");
        }
        return [$review, $operation, $payload, $year];
    }

    /**
     * The replay of an accepted publication: the same actor, reason, version and payload, or nothing.
     *
     * @param array<string, mixed> $review
     * @param array<string, mixed> $payload
     * @return array{operation_id:string, first_version:int, last_version:int, event_ids:list<string>}
     */
    private function accepted(
        StoredEvent $accepted,
        EntityId $actor,
        array $review,
        array $payload,
        EntityId $operation,
    ): array {
        if (
            $accepted->context->actor?->value !== $actor->value ||
            $accepted->context->reason !== $review["reason"] ||
            $accepted->event->playhead() !== $review["expected_version"] + 1 ||
            $this->hash($accepted->event->payload()) !== $this->hash($payload)
        ) {
            throw new ConcurrentModificationException("This publication operation was already used.");
        }
        $this->authorize($actor);
        return [
            "operation_id" => $operation->value,
            "first_version" => $accepted->event->playhead(),
            "last_version" => $accepted->event->playhead(),
            "event_ids" => [(string) $accepted->event->eventId()],
        ];
    }

    /** Explicit, curated publication history; ordinary program lists remain indexed reads.
     * @return array<string, mixed>
     */
    public function versions(EntityId $program, ?string $cursor = null): array
    {
        $actor = $this->access->requirePermission("sis:catalog:manage");
        $this->catalog->get("programs", $program);
        $page = $this->history->page($this->stream($program), $cursor, 20);
        $items = [];
        foreach ($page->events as $stored) {
            if (!($stored->event instanceof ProgramDefinitionWasPublished)) {
                throw new CorruptHistoryException();
            }
            $payload = $stored->event->payload();
            unset($payload["previous_version_id"], $payload["previous_catalog_id"]);
            $items[] = $payload + [
                "version" => $stored->event->playhead(),
                "effective_at" => $stored->context->describe()["effective_at"],
                "recorded_at" => $stored->recordedAt->format(DATE_ATOM),
            ];
        }
        $this->authorize($actor);
        return [
            "items" => $items,
            "next_cursor" => $page->nextCursor,
            "through_version" => $page->throughVersion,
        ];
    }

    /** Verify an explicit immutable publication for another authorized catalog workflow. */
    public function published(EntityId $program, EntityId $version): array
    {
        $actor = $this->access->requirePermission('sis:catalog:manage');
        $retained = $this->details->retained($version);
        if ($retained === null || $retained['program_id'] !== $program->value) {
            throw new \Domain\Shared\Exception\RecordNotFoundException('Program publication unavailable.');
        }
        $year = new EntityId($retained['academic_year_id']);
        [, $accepted] = $this->load($program, $year, $version);
        if ($accepted === null) {
            throw new CorruptHistoryException();
        }
        $payload = $accepted->event->payload();
        $expected = ['program_id' => $program->value, 'academic_year_id' => $year->value,
            'academic_year_code' => $payload['academic_year_code'],
            'catalog_revision' => $payload['catalog_revision'], 'stream_version' => $accepted->event->playhead(),
            'definition' => $payload['definition'], 'specializations' => $payload['specializations']];
        if ($this->hash($retained) !== $this->hash($expected)) {
            throw new CorruptHistoryException();
        }
        $this->authorize($actor);
        return $retained;
    }

    /** @return array{ProgramPublication, ?StoredEvent, ?StoredEvent} */
    private function load(EntityId $program, EntityId $year, ?EntityId $operation = null): array
    {
        $root = ProgramPublication::root($this->stream($program)->aggregateId);
        $accepted = $latestYear = null;
        $cursor = null;
        $budget = new HistoryReadBudget();
        do {
            $page = $budget->page($this->history, $this->stream($program), $cursor);
            foreach ($page->events as $stored) {
                $root->acceptHistorical($stored->event);
                $payload = $stored->event->payload();
                if ($payload["academic_year_id"] === $year->value) {
                    if (
                        $latestYear !== null &&
                        ($payload["previous_catalog_id"] !== $latestYear->event->payload()["version_id"] ||
                            $payload["catalog_revision"] <= $latestYear->event->payload()["catalog_revision"])
                    ) {
                        throw new CorruptHistoryException();
                    }
                    $latestYear = $stored;
                }
                if ($operation !== null && $payload["version_id"] === $operation->value) {
                    if ($accepted !== null || $stored->context->correlation?->value !== $operation->value) {
                        throw new CorruptHistoryException();
                    }
                    $accepted = $stored;
                }
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        return [$root, $accepted, $latestYear];
    }

    private function assertCurrent(EntityId $program, EntityId $year, ?StoredEvent $latest): void
    {
        if ($latest === null) {
            return;
        }
        $payload = $latest->event->payload();
        $retained = $this->details->retained(new EntityId($payload["version_id"]));
        $expected = [
            "program_id" => $program->value,
            "academic_year_id" => $year->value,
            "academic_year_code" => $payload["academic_year_code"],
            "catalog_revision" => $payload["catalog_revision"],
            "stream_version" => $latest->event->playhead(),
            "definition" => $payload["definition"],
            "specializations" => $payload["specializations"],
        ];
        if (
            $retained === null ||
            $this->hash($retained) !== $this->hash($expected) ||
            ($this->details->current($program, $year)["id"] ?? null) !== $payload["version_id"]
        ) {
            throw new CorruptHistoryException();
        }
    }

    /** @param list<EntityId> $additional */
    private function lockChoices(EntityId $program, array $additional = []): void
    {
        $draft = $this->details->draft($program);
        $owners = $this->specializations->classificationIds($program);
        $programOwners = $this->ownershipIds($draft);
        $ids = [
            ...$owners,
            ...$programOwners,
            ...array_map(static fn(EntityId $id): string => $id->value, $additional),
            ...$draft["additional_campus_ids"],
        ];
        foreach (ClassificationKind::programKinds() as $kind) {
            if ($draft[$kind->value . "_id"] !== null) {
                $ids[] = $draft[$kind->value . "_id"];
            }
        }
        foreach ($additional as $reference) {
            $row = $this->classifications->get($reference);
            if ($row['kind'] === 'department' && $row['school_id'] !== null) {
                $ids[] = $row['school_id'];
            }
        }
        $ids = array_unique($ids);
        sort($ids, SORT_STRING);
        foreach ($ids as $id) {
            $this->classifications->lock(new EntityId($id));
        }
        if (
            $this->specializations->classificationIds($program) !== $owners
            || $this->ownershipIds($this->details->draft($program)) !== $programOwners
        ) {
            throw new ConcurrentModificationException(
                'Component organization changed while preparing publication. Review again.',
            );
        }
    }

    private function definition(EntityId $program): ProgramDefinition
    {
        $core = $this->catalog->get("programs", $program);
        $draft = $this->details->draft($program);
        $choices = [];
        foreach (ClassificationKind::programKinds() as $kind) {
            $id = $draft[$kind->value . "_id"];
            $row = $id === null ? null : $this->classifications->get(new EntityId($id));
            if ($row !== null && $row["kind"] !== $kind->value) {
                throw new CorruptHistoryException();
            }
            $choices[$kind->value] =
            $row === null ? null : array_intersect_key($row, array_flip(["id", "code", "title"]));
        }
        $primary = $draft['department_id'];
        $choices['department_school'] = $primary === null ? null
        : $this->classifications->get(new EntityId($primary))['school'];
        $choices['additional_departments'] = array_map(function (string $id): array {
            return \Domain\Catalog\ValueObject\DepartmentDefinition::fromClassification(
                $this->classifications->get(new EntityId($id)),
            )->data;
        }, $draft['additional_department_ids']);
        $choices["additional_campuses"] = [];
        foreach ($draft["additional_campus_ids"] as $id) {
            $row = $this->classifications->get(new EntityId($id));
            if ($row["kind"] !== "campus") {
                throw new CorruptHistoryException();
            }
            $choices["additional_campuses"][] = array_intersect_key(
                $row,
                array_flip(["id", "code", "title"]),
            );
        }
        return ProgramDefinition::fromArray([
            "code" => $core["code"],
            "title" => $core["title"],
            "description" => $draft["description"],
            "classifications" => $choices,
        ]);
    }

    /** @return array{id:string, code:string} */
    private function year(EntityId $year): array
    {
        $row = $this->calendar->year($year);
        $this->cohorts->year($year);
        return ["id" => $year->value, "code" => $row["code"]];
    }

    /** @param array<string, mixed> $review
     * @return array<string, mixed>
     */
    private function payload(array $review): array
    {
        $fields = [
            "operation_id",
            "previous_version_id",
            "academic_year_id",
            "academic_year_code",
            "catalog_revision",
            "previous_catalog_id",
            "definition",
            "specializations",
        ];
        foreach ($fields as $field) {
            if (!array_key_exists($field, $review)) {
                throw new InvalidArgumentException("Provide a complete reviewed program publication.");
            }
        }
        return [
            "version_id" => $review["operation_id"],
            "previous_version_id" => $review["previous_version_id"],
            "academic_year_id" => $review["academic_year_id"],
            "academic_year_code" => $review["academic_year_code"],
            "catalog_revision" => $review["catalog_revision"],
            "previous_catalog_id" => $review["previous_catalog_id"],
            "definition" => $review["definition"],
            "specializations" => $review["specializations"],
        ];
    }

    private function authorize(EntityId $actor): void
    {
        if (
            $this->access->requirePermission("sis:catalog:manage")->value !== $actor->value
            || $this->access->authenticatedUserId()->value !== $actor->value
        ) {
            throw new AccessDeniedException("Access denied.");
        }
    }

    /** @return list<string> */
    private function ownershipIds(array $draft): array
    {
        $ids = array_filter([$draft['department_id'], ...$draft['additional_department_ids']]);
        foreach ($ids as $id) {
            $row = $this->classifications->get(new EntityId($id));
            if ($row['school_id'] !== null) {
                $ids[] = $row['school_id'];
            }
        }
        $ids = array_values(array_unique($ids));
        sort($ids, SORT_STRING);
        return $ids;
    }

    private function stream(EntityId $program): StreamReference
    {
        return new StreamReference(new ProgramPublicationId($program->value), "program_publication");
    }

    /** @param array<mixed> $value */
    private function hash(array $value): string
    {
        $normalize = function (mixed $v) use (&$normalize): mixed {
            if (!is_array($v)) {
                return $v;
            }
            ksort($v);
            return array_map($normalize, $v);
        };
        return hash("sha256", json_encode($normalize($value), JSON_THROW_ON_ERROR));
    }
}
