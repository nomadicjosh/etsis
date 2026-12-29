<?php

declare(strict_types=1);

namespace Domain\Registration\Service;

use Domain\Catalog\Course;
use Domain\Gradebook\ValueObject\PublishedGradeId;
use Domain\Registration\Enrollment;
use Domain\Registration\EnrollmentHistory;
use Domain\Registration\Event\EnrollmentWasEstablished;
use Domain\Registration\Event\EnrollmentWasClosed;
use Domain\Registration\Repository\EnrollmentHistoryRepository;
use Domain\Registration\Section;
use Domain\Registration\ValueObject\EnrollmentFacts;
use Domain\Registration\ValueObject\EnrollmentHistoryId;
use Domain\Registration\ValueObject\PrerequisiteDecision;
use Domain\Registration\ValueObject\ReinstatementOfferingReview;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use Domain\Registration\ValueObject\GraduateEnrollmentEvidence;

/** Internal ledger: registration/drop services own current authorization and student/person/section locks. */
final readonly class EnrollmentLedger
{
    public function __construct(
        private EnrollmentHistoryRepository $records,
        private HistoricalEventStore $history,
        private StudentAccess $access,
        private Clock $clock,
        private \Domain\Registration\Repository\SectionVersionRepository $versions,
        private GraduateEvidenceReader $graduate,
        private ProgramCampusEligibility $campuses,
    ) {
    }
    /** @param array<string,mixed> $eligibility */
    public function accept(
        Enrollment $enrollment,
        Section $section,
        Course $course,
        #[\SensitiveParameter] array $eligibility,
        EntityId $actor,
        PrerequisiteDecision $prerequisites,
        #[\SensitiveParameter]
        \Domain\Registration\ValueObject\RegistrationScheduleDecision $schedule,
        ?HistoryReadBudget $budget = null,
        ?RegistrationCourseRead $courseRead = null,
        ?\Domain\Registration\ValueObject\CoRequisiteDecision $corequisites = null,
        ?\Domain\Registration\RegistrationWindow $window = null,
        ?array $graduateEvidence = null,
        ?array $campusEvidence = null,
        ?\Domain\Registration\ValueObject\SelectedRegistrationCredits $creditChoice = null,
    ): void {
        $this->actor($actor);
        if (
            $enrollment->sectionId->value !== $section->id->value ||
            $enrollment->termId->value !== $section->termId->value ||
            $course->id->value !== $section->courseId->value
        ) {
            throw new CorruptHistoryException();
        }
        $this->verifyCourse($course, $budget ?? new HistoryReadBudget(), $courseRead);
        $selected = $this->verifyOffering($section, $course);
        $this->verifyCompletionAnchor($prerequisites, $selected);
        if (
            ($enrollment->basis === \Domain\Registration\Enum\EnrollmentBasis::Audit ? null :
            \Domain\Registration\ValueObject\SelectedRegistrationCredits::choose(
                $section,
                $course,
                $creditChoice?->milli
            ))?->values() !== $creditChoice?->values()
        ) {
            throw new CorruptHistoryException();
        }
        if (
            $schedule->blocked() ||
            $schedule->facts["student_id"] !== $enrollment->studentId->value ||
            $schedule->facts["target_section_id"] !== $section->id->value
        ) {
            throw new CorruptHistoryException();
        }
        if ($prerequisites->permission !== null) {
            $permission = $prerequisites->permission->data;
            if (
                $permission['student_id'] !== $enrollment->studentId->value ||
                $permission['section_id'] !== $section->id->value ||
                $permission['term_id'] !== $section->termId->value ||
                $permission['course_version_id'] !== $course->publicationVersionId?->value ||
                new \DateTimeImmutable($permission['expires_at']) <= $this->clock->now()
            ) {
                throw new CorruptHistoryException();
            }
        }
        if ($enrollment->basis === \Domain\Registration\Enum\EnrollmentBasis::Audit) {
            \Domain\Registration\ValueObject\CourseAuditing::requireAllowed($section, $eligibility['by_staff']);
        }
        $metadata = [
            ...$enrollment->basis === \Domain\Registration\Enum\EnrollmentBasis::Audit
                ? ['auditing_policy' => $section->auditing->facts()] : [],
            "__aggregate_type" => "enrollment",
            "prerequisite_evidence" => $prerequisites->retained(),
            "schedule_evidence" => $schedule->facts,
        ];
        if ($campusEvidence !== null) {
            $proof = new \Domain\Registration\ValueObject\ProgramCampusEvidence($campusEvidence);
            $proof->routing(
                $enrollment->studentId->value,
                $section->id->value,
                $selected?->publication->value,
                $prerequisites->assignment->value
            );
            $this->campuses->verify($proof, $budget ?? new HistoryReadBudget());
            $metadata['program_campus_evidence'] = $campusEvidence;
        }
        if ($section->programPolicy->requireCampus && $campusEvidence === null) {
            throw new CorruptHistoryException();
        }
        if ($graduateEvidence !== null) {
            $proof = new GraduateEnrollmentEvidence($graduateEvidence);
            $proof->routing(
                $enrollment->studentId->value,
                $section->id->value,
                $course->publicationVersionId?->value,
                $selected?->publication->value,
                $prerequisites->assignment->value
            );
            $this->graduate->verify($proof, $budget ?? new HistoryReadBudget());
            $metadata['graduate_course_evidence'] = $graduateEvidence;
        }
        $required = $course->prerequisiteGroups?->corequisites ?? [];
        if (
            $required !== ($corequisites?->facts['required'] ?? []) ||
            ($corequisites !== null && ($corequisites->facts['student_id'] !== $enrollment->studentId->value ||
                $corequisites->facts['term_id'] !== $section->termId->value ||
                $corequisites->facts['assignment_id'] !== $prerequisites->assignment->value))
        ) {
            throw new CorruptHistoryException();
        }
        if ($corequisites !== null) {
            $metadata['corequisite_evidence'] = $corequisites->retained();
        }
        if ($window?->reference !== null) {
            if (
                $window->reference['term_id'] !== $enrollment->termId->value ||
                $window->values() != array_intersect_key(
                    $eligibility,
                    array_flip(['opens_at', 'closes_at', 'course_limit']),
                )
            ) {
                throw new CorruptHistoryException();
            }
            $metadata['registration_window'] = $window->reference;
        }
        if ($selected !== null) {
            $metadata["section_version_id"] = $selected->publication->value;
        }
        if ($creditChoice !== null) {
            $metadata["student_credit_choice"] = $creditChoice->values();
        }
        $seat = $this->nextSeat($section, 1);
        $event = EnrollmentWasEstablished::occur(
            new EnrollmentHistoryId($enrollment->id->value),
            [
                "decision_id" => $enrollment->id->value,
                "provenance" => "registered",
                "enrollment" => EnrollmentFacts::fromEnrollment($enrollment)
                    ->facts,
                "source" => $this->source(
                    $section,
                    $enrollment->termId,
                    $course->publicationVersionId,
                ),
                "eligibility" => $eligibility,
                "seat" => $seat,
            ],
            $metadata,
        )->withPlayhead(1);
        $this->history->append(
            $this->stream($enrollment->id),
            $enrollment->id,
            0,
            new EventContext(
                $actor,
                $enrollment->registeredAt,
                $enrollment->id,
                reason: "Registration accepted after eligibility and seat checks.",
            ),
            [$event],
        );
        $root = EnrollmentHistory::root(
            new EnrollmentHistoryId($enrollment->id->value),
        );
        $root->acceptHistorical($event);
        $this->project($root, null);
    }
    public function verifyExisting(
        Enrollment $enrollment,
        Section $section,
        ?HistoryReadBudget $budget = null,
    ): EnrollmentHistory {
        $root = $this->load($enrollment->id, $budget);
        $this->head($section);
        return $root;
    }

    public function assessCampus(
        \Domain\Student\StudentProgram $pursuit,
        Section $section,
        HistoryReadBudget $budget
    ): array {
        return $this->campuses->assess($pursuit, $section, $budget);
    }
    /** @param array<string,mixed> $outcome */
    public function close(
        Enrollment $closed,
        Section $section,
        array $outcome,
        EventContext $context,
        ?HistoryReadBudget $budget = null,
        ?\Domain\Registration\ValueObject\CoRequisiteDropDecision $corequisites = null,
    ): void {
        if ($context->actor === null || $context->correlation === null) {
            throw new \InvalidArgumentException(
                "A trusted registration context is required.",
            );
        }
        $this->actor($context->actor);
        $root = $this->load($closed->id, $budget);
        $before =
        $this->records->current($closed->id) ??
        throw new CorruptHistoryException();
        if ($root->playhead() === 0) {
            $op = PublishedGradeId::forVersion(
                $context->correlation,
                "registration.observe." . $closed->id->value,
            );
            $base = EnrollmentWasEstablished::occur(
                new EnrollmentHistoryId($closed->id->value),
                [
                    "decision_id" => $op->value,
                    "provenance" => "observed_existing",
                    "enrollment" => $before,
                    "source" => $this->source($section, $closed->termId, null),
                    "eligibility" => null,
                    "seat" => null,
                ],
                ["__aggregate_type" => "enrollment"],
            )->withPlayhead(1);
            $this->history->append(
                $this->stream($closed->id),
                $op,
                0,
                new EventContext(
                    $context->actor,
                    $this->clock->now(),
                    $context->correlation,
                    reason: "Existing enrollment observed before its reviewed closure; " .
                        "earlier decision context is unknown.",
                ),
                [$base],
            );
            $root->acceptHistorical($base);
        }
        $operation = PublishedGradeId::forVersion(
            $context->correlation,
            "registration.close." . $closed->id->value,
        );
        $event = EnrollmentWasClosed::occur(
            new EnrollmentHistoryId($closed->id->value),
            [
                "decision_id" => $operation->value,
                "previous_decision_id" => $root->decision(),
                "status" => $closed->status->value,
                "status_at" => EnrollmentFacts::utc($closed->statusAt),
                "policy" => [
                    "grace_ends_on" => $outcome["grace_ends_on"],
                    "version" => $outcome["policy_version"],
                    "remove_current" => $outcome["delete_records"],
                ],
                "seat" => $this->nextSeat($section, -1),
            ],
            ["__aggregate_type" => "enrollment"] + ($corequisites === null ? [] :
                ['corequisite_drop_evidence' => $corequisites->facts]),
        )->withPlayhead($root->playhead() + 1);
        $this->history->append(
            $this->stream($closed->id),
            $operation,
            $root->playhead(),
            new EventContext(
                $context->actor,
                $context->effectiveAt,
                $context->correlation,
                new EntityId(
                    $root->decision() ?? throw new CorruptHistoryException(),
                ),
                $context->reason,
            ),
            [$event],
        );
        $root->acceptHistorical($event);
        if (
            !$this->same(
                $root->facts(),
                EnrollmentFacts::fromEnrollment($closed)->facts,
            )
        ) {
            throw new CorruptHistoryException();
        }
        $this->project($root, $before["version"]);
    }
    /** Internal exact tracked withdrawal basis; no reconstruction of unknown earlier admission. */
    public function reinstatementBasis(
        Enrollment $enrollment,
        Section $section,
        Course $course,
        HistoryReadBudget $budget,
    ): array {
        $root = $this->load($enrollment->id, $budget);
        if (
            !$root->canReinstate() ||
            $root->source()["course_version_id"] === null
        ) {
            throw new \Domain\Shared\Exception\ValidationException([
                [
                    "field" => "enrollment",
                    "message" => \Codefy\Framework\Helpers\trans(
                        "Reinstatement needs a tracked withdrawal, its original published course " .
                        "and original offering publication. Review unknown or amended definitions with the registrar."
                    ),
                ],
            ]);
        }
        try {
            $publications = $this->reinstatementPublications($root, $section, $budget);
            $review = new ReinstatementOfferingReview([
                'original' => $root->source(),
                'current' => $this->source($section, $enrollment->termId, $course->publicationVersionId),
            ] + ($publications === null ? [] : ['publications' => $publications]));
        } catch (\InvalidArgumentException $error) {
            throw new \Domain\Shared\Exception\ValidationException([
                ['field' => 'enrollment', 'message' => $error->getMessage()],
            ]);
        }
        return [
            "facts" => $root->facts(),
            "status" => $root->reinstatementStatus(),
            "history_version" => $root->playhead(),
            "section_version_id" => $root->sectionVersion(),
            'offering_review' => $review->facts,
        ];
    }
    private function reinstatementPublications(
        EnrollmentHistory $root,
        Section $section,
        HistoryReadBudget $budget
    ): ?array {
        $original = $root->sectionVersion();
        $current = $section->publicationVersionId?->value;
        if ($original === null && $current === null) {
            return null;
        }
        if ($original === null || $current === null) {
            throw new \InvalidArgumentException(\Codefy\Framework\Helpers\trans(
                'An unrecorded offering publication cannot be inferred during reinstatement.'
            ));
        }
        $publications = new RetainedSectionReader($this->history)->publications([
            ['section_id' => $section->id->value, 'version_id' => $original],
            ['section_id' => $section->id->value, 'version_id' => $current],
        ], $budget)[$section->id->value];
        $selected = $this->selectedOffering($section->id) ?? throw new CorruptHistoryException();
        if (
            $selected->publication->value !== $current
            || !hash_equals($selected->fingerprint(), $publications[$current]->fingerprint())
        ) {
            throw new CorruptHistoryException();
        }
        return ['original' => $publications[$original]->describe(), 'current' => $publications[$current]->describe()];
    }
    public function verifyReinstatementOffering(
        Enrollment $enrollment,
        Section $section,
        Course $course,
        array $offeringReview,
        HistoryReadBudget $budget,
    ): void {
        $root = $this->load($enrollment->id, $budget);
        $review = new ReinstatementOfferingReview($offeringReview);
        $review->verifyOriginal($root->source());
        if (
            !$review->references(
                $root->sectionVersion(),
                $section->publicationVersionId?->value,
                $enrollment->sectionId->value,
                $enrollment->termId->value
            ) ||
            !$this->same(
                $review->facts['current'],
                $this->source($section, $enrollment->termId, $course->publicationVersionId),
            )
        ) {
            throw new \Domain\Shared\Exception\ConcurrentModificationException(
                "The reinstated offering facts changed before completion.",
            );
        }
    }
    public function reinstatementReceipt(
        EntityId $enrollment,
        EntityId $operation,
        HistoryReadBudget $budget,
    ): ?array {
        $receipt = $this->load($enrollment, $budget)->reinstatement($operation);
        if ($receipt !== null) {
            $this->verifyReinstatementOperation($operation);
        }
        return $receipt;
    }

    public function verifyReinstatementOperation(EntityId $operation): void
    {
        $decision = \Domain\Shared\ValueObject\DerivedIdentity::from($operation, 'reinstatement.enrollment');
        if ($this->history->verifyOperation($decision) !== 1) {
            throw new CorruptHistoryException();
        }
    }
    /** Caller owns authorization, locks and the common transaction. Academic reinstatement has already succeeded. */
    public function reinstate(
        Enrollment $enrollment,
        Section $section,
        array $academic,
        EntityId $operation,
        string $revision,
        array $evidence,
        array $offeringReview,
        EventContext $context,
        HistoryReadBudget $budget,
    ): Enrollment {
        $this->actor($context->actor ?? throw new CorruptHistoryException());
        $root = $this->load($enrollment->id, $budget);
        $review = new ReinstatementOfferingReview($offeringReview);
        $review->verifyOriginal($root->source());
        if (
            !$this->same($review->facts['current'], $this->source(
                $section,
                $enrollment->termId,
                new EntityId($root->source()['course_version_id'])
            ))
        ) {
            throw new \Domain\Shared\Exception\ConcurrentModificationException();
        }
        if (
            !$root->canReinstate() ||
            $root->facts()["version"] !== $enrollment->version ||
            $evidence["prerequisites"]->assignment->value !== $academic["assignment_id"]
        ) {
            throw new CorruptHistoryException();
        }
        if ($evidence['prerequisites']->groups?->hasRecency()) {
            $this->verifyCompletionAnchor($evidence['prerequisites'], $this->selectedOffering($section->id));
        }
        if ($enrollment->basis === \Domain\Registration\Enum\EnrollmentBasis::Audit) {
            \Domain\Registration\ValueObject\CourseAuditing::requireAllowed($section, true);
        }
        $metadata = [
            ...$enrollment->basis === \Domain\Registration\Enum\EnrollmentBasis::Audit
                ? ['auditing_policy' => $section->auditing->facts()] : [],
            "__aggregate_type" => "enrollment",
            "prerequisite_evidence" => $evidence["prerequisites"]->retained(),
            "schedule_evidence" => $evidence["schedule"]->facts,
            'offering_review' => $review->facts,
        ];
        if (($evidence['campus_evidence'] ?? null) !== null) {
            $proof = new \Domain\Registration\ValueObject\ProgramCampusEvidence($evidence['campus_evidence']);
            $proof->routing(
                $enrollment->studentId->value,
                $section->id->value,
                $section->publicationVersionId?->value,
                $evidence['prerequisites']->assignment->value
            );
            $this->campuses->verify($proof, $budget);
            $metadata['program_campus_evidence'] = $proof->data;
        }
        if ($section->programPolicy->requireCampus && !isset($metadata['program_campus_evidence'])) {
            throw new CorruptHistoryException();
        }
        if ($root->sectionVersion() !== null) {
            $metadata["section_version_id"] = $section->publicationVersionId?->value;
        }
        if (($evidence['graduate_evidence'] ?? null) !== null) {
            $metadata['graduate_course_evidence'] = $evidence['graduate_evidence'];
        }
        if ($evidence["corequisites"] !== null) {
            $metadata["corequisite_evidence"] = $evidence["corequisites"]->retained();
        }
        if ($evidence["window"]->reference !== null) {
            $metadata["registration_window"] = $evidence["window"]->reference;
        }
        unset($metadata["__aggregate_type"]);
        $metadata = ["__aggregate_type" => "enrollment", "reinstatement_evidence" => $metadata];
        $decision = \Domain\Shared\ValueObject\DerivedIdentity::from(
            $operation,
            "reinstatement.enrollment",
        );
        $event = \Domain\Registration\Event\EnrollmentWasReinstated::occur(
            new EnrollmentHistoryId($enrollment->id->value),
            [
                "decision_id" => $decision->value,
                "operation_id" => $operation->value,
                "previous_decision_id" => $root->decision(),
                "status" => $root->reinstatementStatus(),
                "status_at" => EnrollmentFacts::utc(
                    $context->effectiveAt ?? throw new CorruptHistoryException(),
                ),
                "enrollment_version" => $enrollment->version + 1,
                "academic_credit_id" => $academic["credit_id"],
                "academic_version" => $academic["version"],
                "revision" => $revision,
                "intent" => \Domain\Registration\ValueObject\ReinstatementIntent::hash(
                    $enrollment->studentId,
                    $enrollment->sectionId,
                    $enrollment->id,
                    $operation,
                    $revision,
                    $context->reason ?? "",
                ),
                "eligibility" => $evidence["eligibility"],
                "seat" => $this->nextSeat($section, 1, $budget),
            ],
            $metadata,
        )->withPlayhead($root->playhead() + 1);
        $this->history->append(
            $this->stream($enrollment->id),
            $decision,
            $root->playhead(),
            $context,
            [$event],
        );
        $root->acceptHistorical($event, $context);
        $this->project($root, $enrollment->version);
        $facts = $root->facts();
        return new Enrollment(
            $enrollment->id,
            $enrollment->studentId,
            $enrollment->sectionId,
            $enrollment->termId,
            \Domain\Registration\Enum\RegistrationStatus::from($facts["status"]),
            $enrollment->registeredAt,
            $context->effectiveAt,
            $facts["version"],
            $enrollment->basis,
        );
    }
    /** Restricted curated read, after caller authorizes and locks the student/section.
     * @return array<string,mixed> */
    public function summary(
        EntityId $id,
        ?HistoryReadBudget $budget = null,
    ): array {
        $items = [];
        $collect = function (StoredEvent $stored) use (&$items): void {
            $e = $stored->event;
            $p = $e->payload();
            $items[] = [
                "action" => match (true) {
                    $e instanceof \Domain\Registration\Event\EnrollmentWasReinstated => 'reinstated',
                    $e instanceof EnrollmentWasEstablished => $p['provenance'],
                    default => $p['policy']['remove_current'] ? 'early_drop' : 'late_drop',
                },
                "section_sequence" => $p["seat"]["sequence"] ?? null,
                "effective_at" => $stored->context->describe()["effective_at"],
                "recorded_at" => $stored->recordedAt->format(DATE_ATOM),
                ...$e instanceof EnrollmentWasClosed ? [
                    'closure_policy' => $this->closurePolicySummary($p['policy']),
                ] : [],
                ...$e instanceof \Domain\Registration\Event\EnrollmentWasReinstated
                    && isset($e->metadata()['reinstatement_evidence']['offering_review']) ? [
                        'offering_changes' => new ReinstatementOfferingReview(
                            $e->metadata()['reinstatement_evidence']['offering_review']
                        )->summary(),
                    ] : [],
            ];
        };
        $root = $this->load($id, $budget, observe: $collect);
        $f = $root->facts() ?? throw new CorruptHistoryException();
        $s = $root->source() ?? throw new CorruptHistoryException();
        return [
            "enrollment_id" => $id->value,
            "section_version_id" => $root->sectionVersion(),
            "prerequisites" => $root->prerequisiteSummary(),
            "schedule" => $root->scheduleSummary(),
            "registration_window" => $root->registrationWindowSummary(),
            ...($root->creditChoice() === null ? [] : ["selected_credits_milli" => $root->creditChoice()->milli]),
            "student_id" => $f["student_id"],
            "section_id" => $f["section_id"],
            "section_code" => $s["section_code"],
            "term_code" => $s["term_code"],
            "status" => $f["status"],
            "current_records_removed" => $f["status"] === "D",
            "earlier_history_unknown" =>
                $root->provenance() === "observed_existing",
            "items" => $items,
        ];
    }

    /** @return array{grace_ends_on: string, version: ?int}|null */
    private function closurePolicySummary(array $policy): ?array
    {
        $grace = $policy['grace_ends_on'] ?? null;
        $version = $policy['version'] ?? null;
        if ($grace === null && $version === null) {
            return null;
        }
        if (
            !is_string($grace) ||
            !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $grace) ||
            !checkdate((int) substr($grace, 5, 2), (int) substr($grace, 8, 2), (int) substr($grace, 0, 4)) ||
            !is_int($version) || $version < -1
        ) {
            throw new CorruptHistoryException();
        }
        return ['grace_ends_on' => $grace, 'version' => $version === -1 ? null : $version];
    }
    /** Internal verification, after the caller authorizes and locks the student.
     * Includes removed enrollment facts for cross-checking, never for ordinary display.
     * @return array<string,mixed>
     */
    public function evaluationFacts(
        EntityId $enrollment,
        EntityId $student,
        HistoryReadBudget $budget,
    ): array {
        $root = $this->load($enrollment, $budget);
        $facts =
        $root->facts() ??
        ($this->records->current($enrollment) ??
        throw new CorruptHistoryException());
        if ($facts["student_id"] !== $student->value) {
            throw new CorruptHistoryException();
        }
        return [
            "facts" => $facts,
            "history_recorded" => $root->playhead() > 0,
            "earlier_history_unknown" =>
                $root->playhead() === 0 ||
                $root->provenance() === "observed_existing",
            "history_version" => $root->playhead(),
        ] + ($root->corequisites() === null ? [] : ["corequisites" => $root->corequisites()]);
    }
    /**
     * The registration as it was recorded by a past moment, such as a term's census, for a support snapshot. The whole
     * history is verified first; the facts are then replayed only from events recorded by that moment, so a later drop,
     * withdrawal or reinstatement, even one with an earlier effective date, does not change the answer. Returns null
     * when the registration was not yet recorded. Caller authorizes and locks the student.
     *
     * @return array{facts: array<string,mixed>, earlier_history_unknown: bool, history_version: int}|null
     */
    public function factsRecordedBy(
        EntityId $enrollment,
        EntityId $student,
        \DateTimeImmutable $moment,
        HistoryReadBudget $budget,
    ): ?array {
        $current = $this->evaluationFacts($enrollment, $student, $budget);
        if (!$current['history_recorded']) {
            return ['facts' => $current['facts'], 'earlier_history_unknown' => true, 'history_version' => 0];
        }
        $root = EnrollmentHistory::root(new EnrollmentHistoryId($enrollment->value));
        $cursor = null;
        do {
            $page = $budget->page($this->history, $this->stream($enrollment), $cursor);
            foreach ($page->events as $stored) {
                if ($stored->recordedAt > $moment) {
                    break 2;
                }
                $root->acceptHistorical($stored->event, $stored->context);
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        $facts = $root->facts();
        if ($facts === null) {
            return null;
        }
        if ($facts['student_id'] !== $student->value) {
            throw new CorruptHistoryException();
        }
        return [
            'facts' => $facts,
            'earlier_history_unknown' => $root->provenance() === 'observed_existing',
            'history_version' => $root->playhead(),
        ];
    }
    /** Internal evidence for reconciling a removed academic attempt. Caller owns authorization and student locking. */
    public function earlyRemoval(
        EntityId $enrollment,
        EntityId $student,
        EntityId $section,
        EntityId $term,
        HistoryReadBudget $budget,
    ): StoredEvent {
        return $this->removedAttempt($enrollment, $student, $section, $term, $budget)['closure'];
    }

    /** Internal registration evidence for an authorized, locked academic record. */
    public function recordedRegistration(
        EntityId $enrollment,
        EntityId $student,
        EntityId $section,
        HistoryReadBudget $budget
    ): EnrollmentHistory {
        $root = $this->load($enrollment, $budget);
        $facts = $root->facts();
        if ($root->provenance() === 'observed_existing') {
            throw new RecordNotFoundException();
        }
        if (
            $root->provenance() !== 'registered' ||
            ($facts['student_id'] ?? null) !== $student->value ||
            $facts['section_id'] !== $section->value
        ) {
            throw new CorruptHistoryException();
        }
        return $root;
    }

    /** @return array{registration:EnrollmentHistory,closure:StoredEvent} */
    public function removedAttempt(
        EntityId $enrollment,
        EntityId $student,
        EntityId $section,
        EntityId $term,
        HistoryReadBudget $budget
    ): array {
        $root = $this->recordedRegistration($enrollment, $student, $section, $budget);
        $facts = $root->facts();
        if ($facts['status'] !== 'D' || $facts['term_id'] !== $term->value) {
            throw new CorruptHistoryException();
        }
        $budget->checkTime();
        $stored = $this->history->latest($this->stream($enrollment));
        $budget->checkTime();
        if (
            !$stored?->event instanceof EnrollmentWasClosed ||
            $stored->event->playhead() !== $root->playhead() ||
            $stored->event->payload()['decision_id'] !== $root->decision() ||
            $stored->event->payload()['policy']['remove_current'] !== true
        ) {
            throw new CorruptHistoryException();
        }
        return ['registration' => $root, 'closure' => $stored];
    }

    /** Caller has authorized the student and holds the enrollment's registration locks. */
    public function currentClosure(EntityId $enrollment, EntityId $student, HistoryReadBudget $budget): StoredEvent
    {
        $root = $this->load($enrollment, $budget);
        $facts = $root->facts();
        if (
            $root->provenance() !== 'registered' ||
            ($facts['student_id'] ?? null) !== $student->value ||
            !in_array($facts['status'], ['D', 'W'], true)
        ) {
            throw new RecordNotFoundException();
        }
        $budget->checkTime();
        $stored = $this->history->latest($this->stream($enrollment));
        $budget->checkTime();
        if (
            !$stored?->event instanceof EnrollmentWasClosed ||
            $stored->event->playhead() !== $root->playhead() ||
            $stored->event->payload()['decision_id'] !== $root->decision()
        ) {
            throw new CorruptHistoryException();
        }
        return $stored;
    }

    /** Caller verifies the tracked enrollment and holds its student lock before selecting a historical closure. */
    public function withdrawalAtSequence(
        EntityId $enrollment,
        int $sequence,
        HistoryReadBudget $budget,
    ): StoredEvent {
        $cursor = null;
        do {
            $page = $budget->page($this->history, $this->stream($enrollment), $cursor);
            foreach ($page->events as $stored) {
                if (!$stored->event instanceof EnrollmentWasClosed) {
                    continue;
                }
                $payload = $stored->event->payload();
                if (
                    $payload['status'] === 'W' &&
                    $payload['policy']['remove_current'] === false &&
                    $payload['seat']['sequence'] === $sequence
                ) {
                    return $stored;
                }
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        throw new RecordNotFoundException();
    }

    public function notificationSection(EntityId $enrollment, EntityId $student): ?EntityId
    {
        $mapping = $this->records->mapping($enrollment);
        return ($mapping['student_id'] ?? null) === $student->value ? new EntityId($mapping['section_id']) : null;
    }

    /** Minimal protected source for private notices; no notification is created by replay. */
    public function notificationFacts(EntityId $id, EntityId $student, HistoryReadBudget $budget): array
    {
        return $this->recordedOutcome($id, $student, $budget) ?? throw new CorruptHistoryException();
    }

    public function ownerOutcomeFacts(EntityId $id, EntityId $student, HistoryReadBudget $budget): array
    {
        $outcome = $this->recordedOutcome($id, $student, $budget, true) ?? throw new RecordNotFoundException();
        $source = $outcome['source'] ?? throw new CorruptHistoryException();
        unset($outcome['source']);
        $published = null;
        if ($source['course_version_id'] !== null) {
            $published = new \Domain\Catalog\Service\PublishedCourseReader($this->history)->version(
                new EntityId($source['course_id']),
                new EntityId($source['course_version_id']),
                $budget,
            )->definition;
        }
        return $outcome + [
            'term_code' => $source['term_code'],
            'section_code' => $source['section_code'],
            'course_id' => $source['course_id'],
            'course_code' => $published?->code,
            'course_title' => $published?->title,
        ];
    }

    private function recordedOutcome(
        EntityId $id,
        EntityId $student,
        HistoryReadBudget $budget,
        bool $includeProvenance = false,
    ): ?array {
        $root = $this->load($id, $budget);
        $facts = $root->facts();
        if ($facts === null || $root->notificationStatus() === null) {
            return null;
        }
        if ($facts['student_id'] !== $student->value) {
            throw new CorruptHistoryException();
        }
        return [
            'facts' => $facts,
            'decision_id' => $root->decision(),
            'revision' => $root->playhead(),
            'status' => $root->notificationStatus(),
        ] + ($includeProvenance ? ['provenance' => $root->provenance(), 'source' => $root->source()] : []);
    }

    /** Internal recovery read. Retained routes, decisions and publications still have to verify. */
    public function recoveryFacts(
        EntityId $id,
        HistoryReadBudget $budget,
        \Closure $observe,
        bool $checkCurrent = false,
    ): EnrollmentHistory {
        return $this->load($id, $budget, checkCurrent: $checkCurrent, observe: $observe);
    }

    /** Internal replay to reconstruct routing, without reading the selected disposable indexes. */
    public function routingFacts(EntityId $id, HistoryReadBudget $budget, \Closure $observe): EnrollmentHistory
    {
        return $this->load($id, $budget, checkCurrent: false, observe: $observe, checkRouting: false);
    }

    /** Verify the section after rebuilding the selected route, allowing a separate current-row repair. */
    public function verifyRoutingSeatInventory(
        EntityId $id,
        EntityId $section,
        HistoryReadBudget $budget,
        int $seatAdjustment,
    ): void {
        $this->sectionHead($section, $budget, $id, $seatAdjustment);
    }

    /** Verify the ordinary current view and section inventory after a staged repair. */
    public function verifyRecovery(EntityId $id, Section $section, HistoryReadBudget $budget): void
    {
        $this->load($id, $budget);
        $this->head($section, $budget);
    }

    private function load(
        EntityId $id,
        ?HistoryReadBudget $budget = null,
        bool $checkCurrent = true,
        ?\Closure $observe = null,
        bool $checkRouting = true,
    ): EnrollmentHistory {
        $budget ??= new HistoryReadBudget();
        $root = EnrollmentHistory::root(new EnrollmentHistoryId($id->value));
        $offeringReviews = [];
        $offeringReferences = [];
        $cursor = null;
        do {
            $page = $budget->page($this->history, $this->stream($id), $cursor);
            foreach ($page->events as $stored) {
                $root->acceptHistorical($stored->event, $stored->context);
                $observe?->__invoke($stored);
                $review = $stored->event->metadata()['reinstatement_evidence']['offering_review'] ?? null;
                if (isset($review['publications'])) {
                    $offeringReviews[] = new ReinstatementOfferingReview($review);
                    foreach ($review['publications'] as $publication) {
                        $offeringReferences[$publication['version_id']] = [
                            'section_id' => $publication['section_id'], 'version_id' => $publication['version_id'],
                        ];
                    }
                    if (count($offeringReferences) > 200) {
                        throw new \Domain\Shared\EventSourcing\HistoryReadLimitException(
                            \Codefy\Framework\Helpers\trans(
                                'Review this offering history through the institutional bulk process.'
                            )
                        );
                    }
                }
                $graduate = $stored->event->metadata()['graduate_course_evidence']
                ?? $stored->event->metadata()['reinstatement_evidence']['graduate_course_evidence'] ?? null;
                if ($graduate !== null) {
                    $this->graduate->verify(new GraduateEnrollmentEvidence($graduate), $budget);
                }
                $campus = $stored->event->metadata()['program_campus_evidence']
                ?? $stored->event->metadata()['reinstatement_evidence']['program_campus_evidence'] ?? null;
                if ($campus !== null) {
                    $this->campuses->verify(
                        new \Domain\Registration\ValueObject\ProgramCampusEvidence($campus),
                        $budget,
                    );
                }
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        if ($offeringReferences !== []) {
            $publications = new RetainedSectionReader($this->history)->publications(
                array_values($offeringReferences),
                $budget
            );
            foreach ($offeringReviews as $review) {
                $review->verifyRetained($publications);
            }
        }
        $f = $root->facts();
        $m = $checkRouting ? $this->records->mapping($id) : null;
        if ($f === null) {
            if ($m !== null) {
                throw new CorruptHistoryException();
            }
            return $root;
        }
        if (
            ($f['basis'] ?? null) !== 'audit' && $root->sectionVersion() !== null
            && ($this->versions->find(new EntityId($root->sectionVersion()))
                ?->definition->data["student_selectable_credits"] ?? false)
            && $root->creditChoice() === null
        ) {
            throw new CorruptHistoryException();
        }
        if (($f['basis'] ?? null) === 'audit') {
            $retained = $this->versions->find(new EntityId($root->sectionVersion() ??
                throw new CorruptHistoryException()));
            if (
                $retained?->definition->data['auditing'] !== $root->auditingPolicy() ||
                $root->creditChoice() !== null
            ) {
                throw new CorruptHistoryException();
            }
        }
        if ($root->creditChoice() !== null) {
            RegistrationCreditEvidence::verify(
                $root->creditChoice(),
                new EntityId($f["section_id"]),
                new EntityId($root->source()["course_id"]),
                $this->versions,
                $this->history,
                $budget
            );
        }
        if ($checkRouting) {
            $seat = $root->seat() ?? throw new CorruptHistoryException();
            if (
                $m === null ||
                count($m) !== 5 ||
                $m["student_id"] !== $f["student_id"] ||
                $m["section_id"] !== $f["section_id"] ||
                $m["term_id"] !== $f["term_id"] ||
                $m["last_sequence"] !== $seat["sequence"]
            ) {
                throw new CorruptHistoryException();
            }
            if (
                $this->versions->enrollmentVersion($id)?->value !==
                $root->sectionVersion() || $this->versions->enrollmentCredits($id) !== $root->creditChoice()?->milli
            ) {
                throw new CorruptHistoryException();
            }
        }
        if ($checkCurrent) {
            $current = $this->records->current($id);
            if ($f["status"] === "D" ? $current !== null : !$this->same($f, $current)) {
                throw new CorruptHistoryException();
            }
        }
        if ($checkRouting) {
            $indices = $this->records->decisions($id);
            if (count($indices) !== count($root->decisions())) {
                throw new CorruptHistoryException();
            }
            foreach ($root->decisions() as $i => $d) {
                if (!$this->same($indices[$i], $d)) {
                    throw new CorruptHistoryException();
                }
            }
        }
        return $root;
    }
    /** @return array<string,mixed>|null */
    private function head(Section $section, ?HistoryReadBudget $budget = null): ?array
    {
        return $this->sectionHead($section->id, $budget);
    }

    private function sectionHead(
        EntityId $section,
        ?HistoryReadBudget $budget = null,
        ?EntityId $routingRepair = null,
        int $seatAdjustment = 0,
    ): ?array {
        $last = $this->records->latest($section);
        $maximum = $this->records->maximumSequence($section);
        if ($last === null) {
            if ($maximum !== 0) {
                throw new CorruptHistoryException();
            }
            return null;
        }
        if ($last["sequence"] !== $maximum) {
            throw new CorruptHistoryException();
        }
        $root = $this->load(
            new EntityId($last["enrollment_id"]),
            $budget,
            checkCurrent: $last["enrollment_id"] !== $routingRepair?->value,
        );
        $seat = $root->seat();
        if (
            $root->decision() !== $last["id"] ||
            $root->playhead() !== $last["stream_version"] ||
            ($root->facts() ?? throw new CorruptHistoryException())[
                "section_id"
            ] !== $section->value ||
            $seat === null ||
            $seat["sequence"] !== $last["sequence"] ||
            $seat["used_after"] !== $this->records->usedSeats($section) + $seatAdjustment
        ) {
            throw new CorruptHistoryException();
        }
        return $last;
    }
    /** @return array<string,mixed> */
    private function nextSeat(Section $section, int $delta, ?HistoryReadBudget $budget = null): array
    {
        $last = $this->head($section, $budget);
        $before = $this->records->usedSeats($section->id);
        if (
            ($delta === 1 &&
                ($before >= $section->capacity || !$section->active)) ||
            ($delta === -1 && $before < 1)
        ) {
            throw new \Domain\Shared\Exception\ConcurrentModificationException(
                "The section no longer has the reviewed seat availability.",
            );
        }
        return [
            "sequence" => ($last["sequence"] ?? 0) + 1,
            "previous_decision_id" => $last["id"] ?? null,
            "used_before" => $before,
            "used_after" => $before + $delta,
            "capacity" => $section->capacity,
        ];
    }
    /** Internal coordinator read: callers own current student/section authorization. */
    public function selectedOffering(EntityId $section): ?\Domain\Registration\ValueObject\PublishedSectionDefinition
    {
        return SectionOfferingSelection::verify($section, $this->versions, $this->history);
    }

    /** Internal command check; the coordinator owns authorization and offering locks. */
    public function verifyOffering(
        Section $section,
        Course $course,
    ): ?\Domain\Registration\ValueObject\PublishedSectionDefinition {
        $selected = $this->selectedOffering($section->id);
        if (
            $selected?->publication->value !==
            $section->publicationVersionId?->value
        ) {
            throw new CorruptHistoryException();
        }
        if (
            $selected === null &&
            ($section->continuingEducation->mode !== 'inherit' || $course->continuingEducation?->milli !== null)
        ) {
            throw new \DomainException('Publish and select the offered CEUs before registration.');
        }
        if (
            $selected !== null &&
            !$selected->matchesOffering($section, $course)
        ) {
            throw new \DomainException(
                "This offering changed after version selection. Registrar review is required.",
            );
        }
        return $selected;
    }

    public function verifyCourse(Course $course, HistoryReadBudget $budget, ?RegistrationCourseRead $read = null): void
    {
        ($read ?? new RegistrationCourseRead())->verify(
            $course,
            new \Domain\Catalog\Service\PublishedCourseReader($this->history),
            $budget
        );
    }

    private function verifyCompletionAnchor(
        PrerequisiteDecision $decision,
        ?\Domain\Registration\ValueObject\PublishedSectionDefinition $selected,
    ): void {
        if (!$decision->groups?->hasRecency()) {
            return;
        }
        if (
            ($decision->completionAnchor['section_version_id'] ?? null) !== $selected?->publication->value
            || ($decision->completionAnchor['starts_on'] ?? null)
                !== ($selected?->definition->data['instruction_starts_on'] ?? null)
        ) {
            throw new CorruptHistoryException();
        }
    }

    /** @return array<string,mixed> */
    private function source(
        Section $s,
        EntityId $term,
        ?EntityId $courseVersion,
    ): array {
        return [
            "course_id" => $s->courseId->value,
            "course_version_id" => $courseVersion?->value,
            "section_code" => $s->code,
            "term_code" => $this->records->termCode($term),
            "capacity" => $s->capacity,
            "active" => $s->active,
            "web_registration" => $s->webRegistration,
            "fee_minor" => $s->fee->minor,
            "currency" => $s->fee->currency,
            "delivery_mode" => $s->deliveryMode->value,
            "faculty_user_id" => $s->facultyUserId?->value,
        ];
    }
    private function project(
        EnrollmentHistory $root,
        ?int $expectedVersion,
    ): void {
        $f = $root->facts() ?? throw new CorruptHistoryException();
        $seat = $root->seat() ?? throw new CorruptHistoryException();
        $this->records->project($f, $seat["sequence"], $expectedVersion);
        $this->versions->retainEnrollmentVersion(
            new EntityId($f["id"]),
            $root->sectionVersion() === null
                ? null
                : new EntityId($root->sectionVersion()),
            $root->creditChoice()?->milli,
        );
        $last = $root->decisions();
        $this->records->index($last[count($last) - 1]);
    }
    private function stream(EntityId $id): StreamReference
    {
        return new StreamReference(
            new EnrollmentHistoryId($id->value),
            "enrollment",
        );
    }
    private function actor(EntityId $actor): void
    {
        if ($this->access->authenticatedUserId()->value !== $actor->value) {
            throw new \Domain\Shared\Exception\AccessDeniedException(
                "The registration actor changed.",
            );
        }
    }
    /** @param array<string,mixed>|null $a
     * @param array<string,mixed>|null $b */
    private function same(?array $a, ?array $b): bool
    {
        if ($a === null || $b === null) {
            return $a === $b;
        }
        if (count($a) !== count($b)) {
            return false;
        }
        foreach ($a as $key => $v) {
            if (!array_key_exists($key, $b) || $b[$key] !== $v) {
                return false;
            }
        }
        return true;
    }
}
