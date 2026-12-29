<?php

declare(strict_types=1);

namespace Domain\Admissions\Service;

use Domain\Admissions\AdmissionApplication;
use Domain\Admissions\AdmissionDecision;
use Domain\Admissions\Enum\ApplicationStatus;
use Domain\Admissions\Event\AdmissionApplicationWasObserved;
use Domain\Admissions\Event\AdmissionWasDecided;
use Domain\Admissions\Matriculation;
use Domain\Admissions\ValueObject\AdmissionDecisionId;
use Domain\Admissions\ValueObject\AdmissionDecisionSchema;
use Domain\Admissions\ValueObject\AdmissionChecklistProof;
use Domain\Admissions\ValueObject\AdmissionOfferSchema;
use Domain\Admissions\ValueObject\MatriculationId;
use Domain\Gradebook\ValueObject\PublishedGradeId;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventStore;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\StreamReference;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use Qubus\Exception\Data\TypeException;

/** Internal ledger. Entry points authorize, hold the application lock and own the transaction. */
final readonly class AdmissionDecisionLedger
{
    public function __construct(
        private HistoricalEventStore $history,
        private StudentAccess $access,
        private Clock $clock,
        private ApplicationContext $context,
        private \Domain\Admissions\Repository\SubmissionProjection $submissions,
        private \Domain\Admissions\Repository\ApplicationDecisionReviewRepository $decisionReviews,
    ) {
    }
    public function verify(AdmissionApplication $a, ?HistoryReadBudget $budget = null): int
    {
        return $this->load($a, budget: $budget)["root"]->playhead();
    }

    /** @return array{verified:bool, offer_status:?string, offer_respond_by:?string, fee:?array, submission:?array} */
    public function ownerProgress(
        AdmissionApplication $application,
        EntityId $owner,
        HistoryReadBudget $budget,
    ): array {
        $loaded = $this->load($application, budget: $budget);
        $root = $loaded['root'];
        $verified = match ($application->status) {
            ApplicationStatus::Matriculated => ($root->application() === null
                ? $this->verifyMatriculation($application, $application->version - 1, $budget, true)
                : $loaded['matriculation_position']) > 0,
            ApplicationStatus::Submitted => true,
            ApplicationStatus::Accepted => $root->acceptanceKnown(),
            default => $loaded['at'] !== null,
        };
        $offer = $verified && $application->status === ApplicationStatus::Accepted
        ? ($root->offer()['offer'] ?? null)
        : null;
        $offerStatus = ($offer['owner_id'] ?? null) === $owner->value ? $offer['status'] : null;
        if ($offerStatus === 'pending' && AdmissionOfferSchema::deadlinePassed($offer, $this->clock->now())) {
            $offerStatus = 'expired';
        }
        return [
            'verified' => $verified,
            'offer_status' => $offerStatus,
            'offer_respond_by' => in_array($offerStatus, ['pending', 'expired'], true) ? $offer['respond_by'] : null,
            'fee' => $loaded['submission_fee'],
            'submission' => $root->submission()['application'] ?? null,
        ];
    }

    /** Internal read-only inspection; callers capture/recheck projections around this shared replay. */
    public function inspect(
        AdmissionApplication $a,
        HistoryReadBudget $budget,
        ?\Closure $observe = null,
        ?\Closure $revisionArtifact = null,
        ?\Closure $submissionArtifact = null,
    ): array {
        $loaded = $this->load(
            $a,
            budget: $budget,
            observe: $observe,
            revisionArtifact: $revisionArtifact,
            submissionArtifact: $submissionArtifact,
        );
        $matriculation = $loaded['matriculation_position'];
        if ($a->status === ApplicationStatus::Matriculated && $loaded['root']->application() === null) {
            $matriculation = $this->verifyMatriculation($a, $a->version - 1, $budget, true, $observe);
        }
        return ['decision_position' => $loaded['root']->playhead(),
            'matriculation_position' => $matriculation,
            'recorded_outcome' => $loaded['at'] !== null && in_array(
                $a->status,
                [ApplicationStatus::Rejected, ApplicationStatus::Withdrawn],
                true,
            ),
            'earlier_history_unknown' => $loaded['root']->submission() === null,
            'submission_fact' => $loaded['submission_fact']];
    }
    public function retainsDocument(AdmissionApplication $application, EntityId $document): bool
    {
        return isset($this->load($application)['evidence_documents'][$document->value]);
    }
    /** Bind a selected answer artifact to the actual submission, not merely its application row. */
    public function verifySubmission(AdmissionApplication $a, EntityId $submission): ?array
    {
        $birth = $this->load($a)["root"]->submission();
        if ($birth !== null && ($birth["source"]["submission"]["id"] ?? null) !== $submission->value) {
            throw new CorruptHistoryException();
        }
        return $birth === null ? null : ['program_id' => $birth['application']['program_id'],
            'entry_term_id' => $birth['application']['entry_term_id'],
            'entry_term_code' => $birth['source']['entry_term_code']];
    }
    /** @return array<string,mixed>|null */
    public function receipt(AdmissionApplication $a, EntityId $operation, EntityId $actor): ?array
    {
        return $this->load($a, $operation, $actor)["receipt"];
    }
    /**
     * @param array<string,mixed> $source
     * @throws TypeException
     */
    public function submitted(
        AdmissionApplication $a,
        array $source,
        string $channel,
        string $authorization,
        ?string $formHash,
        EntityId $operation,
        EntityId $actor,
        ?array $fee = null,
    ): void {
        if (
            $this->access->authenticatedUserId()->value !== $actor->value ||
            $this->load($a)["root"]->playhead() !== 0
        ) {
            throw new CorruptHistoryException();
        }
        $e = \Domain\Admissions\Event\AdmissionApplicationWasSubmitted::occur(
            new AdmissionDecisionId($a->id->value),
            [
                "decision_id" => $operation->value,
                "application" => AdmissionDecisionSchema::facts($a),
                "source" => $source,
                "channel" => $channel,
                "authorization" => $authorization,
                "form_definition_hash" => $formHash,
            ],
            ["__aggregate_type" => "admission_decision"] + ($fee === null ? [] : ["service_fee" => $fee]),
        )->withPlayhead(1);
        $root = AdmissionDecision::root(new AdmissionDecisionId($a->id->value));
        $root->acceptHistorical($e);
        $this->history->append(
            $this->stream($a->id),
            $operation,
            0,
            new EventContext($actor, $this->clock->now(), $operation, origin: "command"),
            [$e],
        );
        $this->submissions->project($this->load($a)['submission_fact'] ?? throw new CorruptHistoryException());
    }
    /**
     * Internal creation receipt. Permission/ownership is always checked by the calling service.
     * @return array<string,mixed>|null */
    public function submissionReceipt(AdmissionApplication $a, EntityId $operation, EntityId $actor): ?array
    {
        $r = $this->load($a);
        $p = $r["root"]->submission();
        if ($p === null || $p["decision_id"] !== $operation->value) {
            return null;
        }
        if ($r["birth_actor"] !== $actor->value) {
            throw new AccessDeniedException("This submission receipt belongs to another actor.");
        }
        return $p;
    }
    public function formReceipt(AdmissionApplication $application, EntityId $submission, EntityId $actor): array
    {
        $loaded = $this->load($application, observe: static function ($stored) use ($submission): void {
            if (
                $stored->event instanceof \Domain\Admissions\Event\AdmissionApplicationWasSubmitted
                && ($stored->operation?->value !== $submission->value
                    || $stored->context->correlation?->value !== $submission->value
                    || $stored->context->origin !== 'command')
            ) {
                throw new CorruptHistoryException();
            }
        });
        $birth = $loaded['root']->submission();
        if (
            $birth === null || $birth['channel'] !== 'form' || $loaded['birth_actor'] !== $actor->value
            || $birth['decision_id'] !== $submission->value
            || $birth['source']['submission']['id'] !== $submission->value
        ) {
            throw new \Domain\Shared\Exception\RecordNotFoundException('Submission not found.');
        }
        if ($this->history->verifyOperation($submission) !== 1) {
            throw new CorruptHistoryException();
        }
        return $birth + ['recorded_at' => $loaded['birth_recorded_at']];
    }

    /** Called after projection CAS succeeds in the same transaction.
     * @param array<string,mixed> $source
     * @return array<string,mixed>
     * @throws TypeException
     */
    public function record(
        AdmissionApplication $before,
        AdmissionApplication $after,
        array $source,
        EntityId $operation,
        EntityId $actor,
        #[\SensitiveParameter] string $reason,
        #[\SensitiveParameter] array $checklist,
        #[\SensitiveParameter] array $evidence = [],
    ): array {
        return $this->append(
            $before,
            $after,
            $source,
            $operation,
            $actor,
            $reason,
            AdmissionWasDecided::class,
            $checklist,
            $evidence
        );
    }
    public function answerReview(AdmissionApplication $a): ?array
    {
        $refs = $this->load($a)['root']->answerRevisions();
        $last = array_key_last($refs);
        $reference = $last === null ? null : $refs[$last];
        return $reference === null ? null : $this->context->revisionReview($a, $reference);
    }
    public function revisionState(AdmissionApplication $a): array
    {
        $root = $this->load($a)['root'];
        return ['birth' => $root->submission(), 'revisions' => $root->answerRevisions(),
            'head' => $root->playhead(), 'initial_entry_term' => $root->initialEntryTerm()];
    }
    /** Artifact/projection CAS already succeeded in the same complete transaction. */
    public function resubmitted(
        AdmissionApplication $before,
        AdmissionApplication $after,
        #[\SensitiveParameter] array $reference,
        EntityId $operation,
        EntityId $actor,
        #[\SensitiveParameter] string $reason,
        \DateTimeImmutable $at
    ): array {
        if ($this->access->authenticatedUserId()->value !== $actor->value) {
            throw new AccessDeniedException('The resubmission actor changed.');
        }
        $root = $this->load($before)['root'];
        $version = $root->playhead();
        // After a decision the correction leaves the application projection and its recorded version untouched.
        $facts = $root->application() ?? throw new CorruptHistoryException();
        $decided = $facts['status'] !== 'submitted';
        if ($decided && $after != $before) {
            throw new CorruptHistoryException();
        }
        $p = ['decision_id' => $operation->value, 'previous_decision_id' => $root->decision(),
            'application_version' => $decided ? $facts['version'] : $after->version, 'revision' => $reference];
        $e = \Domain\Admissions\Event\ApplicationAnswersWereResubmitted::occur(
            new AdmissionDecisionId($before->id->value),
            $p,
            ['__aggregate_type' => 'admission_decision']
        )->withPlayhead($version + 1);
        $root->acceptHistorical($e);
        $this->history->append(
            $this->stream($before->id),
            $operation,
            $version,
            new EventContext($actor, $at, $operation, reason: $reason),
            [$e]
        );
        $this->verify($after);
        return $this->revisionResult($after->id, $p);
    }
    public function answerReceipt(
        AdmissionApplication $application,
        EntityId $revision,
        EntityId $operation,
        EntityId $actor,
    ): ?array {
        $receipt = null;
        $this->load($application, observe: function ($stored) use ($revision, $operation, $actor, &$receipt): void {
            if (!$stored->event instanceof \Domain\Admissions\Event\ApplicationAnswersWereResubmitted) {
                return;
            }
            $payload = $stored->event->payload();
            $ref = $payload['revision'];
            if (
                $ref['id'] !== $revision->value || $payload['decision_id'] !== $operation->value
                || $ref['submitted_by'] !== $actor->value
            ) {
                return;
            }
            if (
                $receipt !== null || $stored->operation?->value !== $operation->value
                || $stored->context->correlation?->value !== $operation->value
                || $stored->context->origin !== 'command' || $this->history->verifyOperation($operation) !== 1
            ) {
                throw new CorruptHistoryException();
            }
            $receipt = ['submitted_at' => $ref['submitted_at']];
        });
        return $receipt;
    }

    private function revisionResult(EntityId $id, array $p): array
    {
        return ['application_id' => $id->value, 'revision_id' => $p['revision']['id'],
            'status' => 'submitted', 'version' => $p['application_version'],
            'submitted_at' => $p['revision']['submitted_at']];
    }
    /** Only recover an offer decision for its original actor and recorded channel. */
    public function offerReceipt(
        AdmissionApplication $application,
        EntityId $operation,
        EntityId $actor,
        bool $mine,
        bool $compare = false,
    ): ?array {
        $result = null;
        $state = $this->load($application, observe: static function ($stored) use ($operation, $actor, $mine, &$result): void {
            if (
                !$stored->event instanceof \Domain\Admissions\Event\AdmissionOfferWasRecorded ||
                $stored->operation?->value !== $operation->value ||
                $stored->context->actor?->value !== $actor->value
            ) {
                return;
            }
            $payload = $stored->event->payload();
            $offer = $payload['offer'];
            if (
                $payload['channel'] !== ($mine ? 'applicant' : 'staff') ||
                ($mine && $offer['owner_id'] !== $actor->value)
            ) {
                return;
            }
            if ($result !== null || $payload['operation_id'] !== $operation->value) {
                throw new CorruptHistoryException();
            }
            $result = [
                'offer_id' => $offer['id'],
                'action' => $payload['action'],
                'status' => $offer['status'],
                'effective_at' => $stored->context->effectiveAt?->format(DATE_ATOM) ?? throw new CorruptHistoryException(),
            ];
        });
        if ($result !== null && $this->history->verifyOperation($operation) !== 1) {
            throw new CorruptHistoryException();
        }
        if ($result !== null && $compare) {
            $current = $state['root']->offer()['offer'] ?? null;
            if ($mine && ($current['owner_id'] ?? null) !== $actor->value) {
                $current = null;
            }
            $result['current'] = [
                'application_id' => $application->id->value,
                'offer_id' => $current['id'] ?? null,
                'status' => $current['status'] ?? null,
            ];
        }
        return $result;
    }

    /** Verified, selected-application reads only; never replayed for a listing. */
    public function offer(AdmissionApplication $a): ?array
    {
        return $this->load($a)['root']->offer();
    }
    public function entryApproval(AdmissionApplication $a): ?array
    {
        return $this->load($a)['root']->entryApproval();
    }
    /** One restoration for offer/entry eligibility on a selected application. */
    public function offerState(AdmissionApplication $a): array
    {
        $root = $this->load($a)['root'];
        return ['offer' => $root->offer(), 'entry' => $root->entryApproval()];
    }
    /** Projection CAS succeeded in the caller's complete transaction. */
    public function approveEntryTerm(
        AdmissionApplication $before,
        AdmissionApplication $after,
        array $terms,
        array $source,
        EntityId $operation,
        EntityId $actor,
        #[\SensitiveParameter] string $reason
    ): array {
        if ($this->access->authenticatedUserId()->value !== $actor->value) {
            throw new AccessDeniedException('The intake approval actor changed.');
        }
        $root = $this->observe(
            $before,
            $operation,
            $actor,
            $this->context->source($before),
            \Domain\Admissions\Event\AdmissionEntryTermWasApproved::class
        );
        $p = ['decision_id' => $operation->value, 'previous_decision_id' => $root->decision(),
            'application_version' => $after->version, 'kind' => $terms['kind'],
            'before' => $terms['before'], 'after' => $terms['after'], 'source' => $source];
        $version = $root->playhead();
        $event = \Domain\Admissions\Event\AdmissionEntryTermWasApproved::occur(
            new AdmissionDecisionId($before->id->value),
            $p,
            ['__aggregate_type' => 'admission_decision']
        )->withPlayhead($version + 1);
        $root->acceptHistorical($event);
        $at = $this->clock->now();
        $this->history->append(
            $this->stream($before->id),
            $operation,
            $version,
            new EventContext($actor, $at, $operation, reason: $reason),
            [$event]
        );
        $this->closeDecisionReviews($before->id, $at);
        $this->verify($after);
        return $this->entryResult($before->id, $p, $at->format(DATE_ATOM));
    }
    /** The projection CAS is part of the caller's complete transaction. */
    public function correctProgram(
        AdmissionApplication $before,
        AdmissionApplication $after,
        array $programs,
        array $source,
        EntityId $operation,
        EntityId $actor,
        #[\SensitiveParameter] string $reason
    ): array {
        if ($this->access->authenticatedUserId()->value !== $actor->value) {
            throw new AccessDeniedException('The program correction actor changed.');
        }
        $root = $this->observe(
            $before,
            $operation,
            $actor,
            $this->context->source($before),
            \Domain\Admissions\Event\AdmissionProgramWasCorrected::class
        );
        $p = ['decision_id' => $operation->value, 'previous_decision_id' => $root->decision(),
            'application_version' => $after->version, 'before' => $programs['before'],
            'after' => $programs['after'], 'source' => $source, 'shared_form' => $programs['target_form']];
        $version = $root->playhead();
        $event = \Domain\Admissions\Event\AdmissionProgramWasCorrected::occur(
            new AdmissionDecisionId($before->id->value),
            $p,
            ['__aggregate_type' => 'admission_decision']
        )->withPlayhead($version + 1);
        $root->acceptHistorical($event);
        $at = $this->clock->now();
        $this->history->append(
            $this->stream($before->id),
            $operation,
            $version,
            new EventContext($actor, $at, $operation, reason: $reason),
            [$event]
        );
        $this->verify($after);
        return $this->programResult($before->id, $p, $at->format(DATE_ATOM));
    }

    private function programResult(EntityId $id, array $p, string $at): array
    {
        $before = $p['before'];
        $after = $p['after'];
        ksort($before);
        ksort($after);
        return ['application_id' => $id->value, 'decision_id' => $p['decision_id'], 'kind' => 'program_correction',
            'status' => 'submitted', 'version' => $p['application_version'], 'before' => $before,
            'after' => $after, 'effective_at' => $at];
    }

    private function entryResult(EntityId $id, array $p, string $at): array
    {
        $before = $p['before'];
        $after = $p['after'];
        ksort($before);
        ksort($after);
        return ['application_id' => $id->value, 'decision_id' => $p['decision_id'], 'kind' => $p['kind'],
            'status' => \Domain\Admissions\ValueObject\AdmissionDeferralSchema::correction($p['kind'])
                ? 'submitted' : 'accepted', 'version' => $p['application_version'], 'before' => $before,
            'after' => $after, 'effective_at' => $at];
    }
    public function hasRecordedAcceptance(AdmissionApplication $a): bool
    {
        return $this->load($a)['root']->acceptanceKnown();
    }
    /** Projection CAS has succeeded in the caller's transaction. @return array<string,mixed> */
    public function recordOffer(
        AdmissionApplication $before,
        AdmissionApplication $after,
        #[\SensitiveParameter] array $payload,
        EntityId $operation,
        EntityId $actor,
        #[\SensitiveParameter] string $reason,
    ): array {
        if ($this->access->authenticatedUserId()->value !== $actor->value) {
            throw new AccessDeniedException('The admissions actor changed.');
        }
        $root = $this->observe(
            $before,
            $operation,
            $actor,
            $this->context->source($before),
            \Domain\Admissions\Event\AdmissionOfferWasRecorded::class
        );
        $payload['operation_id'] = $operation->value;
        $payload['previous_operation_id'] = $root->lastOfferOperation();
        $payload['admission_context_id'] = $root->decision();
        $payload['application_version'] = $after->version;
        $version = $root->playhead();
        $event = \Domain\Admissions\Event\AdmissionOfferWasRecorded::occur(
            new AdmissionDecisionId($before->id->value),
            $payload,
            ['__aggregate_type' => 'admission_decision']
        )->withPlayhead($version + 1);
        $root->acceptHistorical($event);
        $at = $this->clock->now();
        $this->history->append(
            $this->stream($before->id),
            $operation,
            $version,
            new EventContext($actor, $at, $operation, reason: $reason),
            [$event]
        );
        $this->verify($after);
        return $this->offerResult($before->id, $payload, $at->format(DATE_ATOM));
    }
    /** @return array<string,mixed> */
    private function offerResult(EntityId $application, #[\SensitiveParameter] array $payload, string $at): array
    {
        ksort($payload['offer']);
        return ['application_id' => $application->value, 'operation_id' => $payload['operation_id'],
            'action' => $payload['action'], 'offer' => $payload['offer'],
            'version' => $payload['application_version'], 'effective_at' => $at];
    }
    /** Observe older current state explicitly; never fabricate its earlier acceptance. */
    private function observe(
        AdmissionApplication $before,
        EntityId $operation,
        EntityId $actor,
        array $source,
        string $class
    ): AdmissionDecision {
        $root = $this->load($before)['root'];
        $at = $this->clock->now();
        if ($root->playhead() === 0) {
            $submitted = $before->status === ApplicationStatus::Submitted;
            $observation = PublishedGradeId::forVersion(
                $operation,
                $submitted ? 'admissions.observation' : 'admissions.decision.observation'
            );
            $payload = ['decision_id' => $observation->value, 'application' => AdmissionDecisionSchema::facts($before)];
            $observationClass = AdmissionApplicationWasObserved::class;
            if (!$submitted) {
                $payload['source'] = $source;
                $observationClass = \Domain\Admissions\Event\AdmissionDecisionWasObserved::class;
            }
            $observed = $observationClass::occur(
                new AdmissionDecisionId($before->id->value),
                $payload,
                ['__aggregate_type' => 'admission_decision']
            )->withPlayhead(1);
            $root->acceptHistorical($observed);
            $this->history->append(
                $this->stream($before->id),
                $observation,
                0,
                new EventContext($actor, $at, $operation, reason: $submitted
                    ? 'Submitted application observed before this decision; earlier history is unknown.'
                    : ($class === \Domain\Admissions\Event\AdmissionEntryTermWasApproved::class
                        ? 'Current admission outcome observed before intake approval; '
                            . 'earlier decision history is unknown.'
                        : ($class === \Domain\Admissions\Event\AdmissionOfferWasRecorded::class
                        ? 'Current admissions outcome observed before an offer; earlier decision history is unknown.'
                        : ($class === \Domain\Admissions\Event\AdmissionReviewStateWasChanged::class
                        ? 'Current admissions outcome observed before a review-state change; '
                            . 'earlier decision history is unknown.'
                        : 'Current admissions outcome observed before correction; '
                            . 'its earlier decision history is unknown.')))),
                [$observed]
            );
        }
        return $root;
    }
    /** @return array<string,mixed> */
    public function current(AdmissionApplication $a): array
    {
        $r = $this->load($a);
        return [
            "status" => $a->status->value,
            "version" => $a->version,
            "history_recorded" => $r["at"] !== null,
            "decision_id" => $r["root"]->decision(),
            "effective_at" => $r["at"],
            "source" => AdmissionDecisionSchema::displaySource(
                $r["root"]->source() ?? $this->context->source($a),
            ),
        ];
    }
    /**
     * Projection CAS has succeeded; the authorized entry point owns the transaction.
     * @param array<string,mixed> $source
     * @return array<string,mixed>
     * @throws TypeException
     */
    public function correct(
        AdmissionApplication $before,
        AdmissionApplication $after,
        array $source,
        EntityId $operation,
        EntityId $actor,
        #[\SensitiveParameter] string $reason,
        #[\SensitiveParameter] array $checklist,
        #[\SensitiveParameter] array $evidence = [],
    ): array {
        return $this->append(
            $before,
            $after,
            $source,
            $operation,
            $actor,
            $reason,
            \Domain\Admissions\Event\AdmissionDecisionWasCorrected::class,
            $checklist,
            $evidence
        );
    }
    /** @param array<string,mixed> $source @return array<string,mixed> */
    public function changeReviewState(
        AdmissionApplication $before,
        AdmissionApplication $after,
        array $source,
        EntityId $operation,
        EntityId $actor,
        #[\SensitiveParameter] string $reason,
        #[\SensitiveParameter] ?array $withdrawal = null,
    ): array {
        return $this->append(
            $before,
            $after,
            $source,
            $operation,
            $actor,
            $reason,
            \Domain\Admissions\Event\AdmissionReviewStateWasChanged::class,
            null,
            [],
            $withdrawal
        );
    }
    /** @param array<string,mixed> $source @param list<array<string,mixed>> $evidence
     * @param class-string<\Codefy\Domain\EventSourcing\AggregateChanged> $class
     * @return array<string,mixed> */
    private function append(
        AdmissionApplication $before,
        AdmissionApplication $after,
        array $source,
        EntityId $operation,
        EntityId $actor,
        #[\SensitiveParameter] string $reason,
        string $class,
        #[\SensitiveParameter] ?array $checklist,
        #[\SensitiveParameter] array $evidence = [],
        #[\SensitiveParameter] ?array $withdrawal = null,
    ): array {
        if ($this->access->authenticatedUserId()->value !== $actor->value) {
            throw new AccessDeniedException('The admissions actor changed.');
        }
        $at = $this->clock->now();
        $root = $this->observe($before, $operation, $actor, $source, $class);
        $previous = new EntityId($root->decision() ?? throw new CorruptHistoryException());
        $version = $root->playhead();
        $payload = ['decision_id' => $operation->value, 'previous_decision_id' => $previous->value,
            'status' => $after->status->value, 'application_version' => $after->version, 'source' => $source];
        if ($class !== AdmissionWasDecided::class) {
            $payload['previous_status'] = $before->status->value;
        }
        $metadata = ['__aggregate_type' => 'admission_decision'];
        if ($checklist !== null) {
            $metadata['admission_checklist'] = $checklist;
        }
        if ($withdrawal !== null) {
            $metadata['admission_withdrawal'] = $withdrawal;
        }
        if ($class !== \Domain\Admissions\Event\AdmissionReviewStateWasChanged::class) {
            $metadata['admission_evidence'] = $evidence;
        }
        $event = $class::occur(new AdmissionDecisionId($before->id->value), $payload, $metadata)
            ->withPlayhead($version + 1);
        $root->acceptHistorical($event);
        $this->history->append(
            $this->stream($before->id),
            $operation,
            $version,
            new EventContext($actor, $at, $operation, $previous, $reason),
            [$event]
        );
        // A later recorded decision answers any open review of answers corrected after the earlier one.
        $this->closeDecisionReviews($before->id, $at);
        $this->verify($after);
        return $this->result($root, $at->format(DATE_ATOM));
    }
    /** @return array<string,mixed> */
    public function timeline(AdmissionApplication $a, ?string $cursor = null): array
    {
        $r = $this->load($a);
        $birth = $r["root"]->submission();
        $submission =
        $birth === null
        ? null
        : [
                    "source" => AdmissionDecisionSchema::displaySource($birth["source"]),
                    "channel" => $birth["channel"],
                    "authorization" => $birth["authorization"],
                    "effective_at" => $r["birth_at"],
                    "recorded_at" => $r["birth_recorded_at"],
                ];
        $source = $r["root"]->source();
        $page = $this->history->page($this->stream($a->id), $cursor, 10);
        $items = [];
        foreach ($page->events as $stored) {
            $e = $stored->event;
            $p = $e->payload();
            $observed =
            $e instanceof AdmissionApplicationWasObserved ||
            $e instanceof \Domain\Admissions\Event\AdmissionDecisionWasObserved;
            $initial = $e instanceof \Domain\Admissions\Event\AdmissionApplicationWasSubmitted;
            $correction = $e instanceof \Domain\Admissions\Event\AdmissionDecisionWasCorrected;
            $reviewState = $e instanceof \Domain\Admissions\Event\AdmissionReviewStateWasChanged;
            $offer = $e instanceof \Domain\Admissions\Event\AdmissionOfferWasRecorded;
            $revision = $e instanceof \Domain\Admissions\Event\ApplicationAnswersWereResubmitted;
            $entry = $e instanceof \Domain\Admissions\Event\AdmissionEntryTermWasApproved;
            $program = $e instanceof \Domain\Admissions\Event\AdmissionProgramWasCorrected;
            $kind = match (true) {
                $program => 'program_correction',
                $revision => 'resubmission',
                $entry => 'entry_' . $p['kind'],
                $offer => 'offer_' . $p['action'],
                $observed => 'observation',
                $initial => 'submission',
                $correction => 'correction',
                $reviewState => $p['status'] === 'withdrawn' ? 'withdrawal' : 'review_resumed',
                default => 'decision',
            };
            $status = match (true) {
                $revision => $r['root']->answerRevisionStatus($p['revision']['id']) ?? 'submitted',
                $program => 'submitted',
                $entry => \Domain\Admissions\ValueObject\AdmissionDeferralSchema::correction($p['kind'])
                ? 'submitted' : 'accepted',
                $offer => $p['offer']['status'],
                default => $p['status'] ?? $p['application']['status'],
            };
            $items[] = [
                'position' => $e->playhead(),
                'kind' => $kind,
                'status' => $status,
                "checklist" => array_key_exists('admission_checklist', $e->metadata())
                    ? AdmissionChecklistProof::summary($e->metaParam('admission_checklist')) : null,
                "answer_revision_id" => $revision ? $p["revision"]["id"] : null,
                "program" => $program ? ["before" => $p["before"], "after" => $p["after"]] : null,
                "entry" => $entry ? ["before" => $p["before"], "after" => $p["after"]] : null,
                "offer" => $offer ? $p["offer"] : null,
                "previous_status" => $p["previous_status"] ?? null,
                "withdrawal_channel" => $e->metaParam('admission_withdrawal')['channel'] ?? null,
                "source" => isset($p["source"]) ? AdmissionDecisionSchema::displaySource($p["source"]) : null,
                "effective_at" => $observed ? null : $stored->context->effectiveAt?->format(DATE_ATOM),
                "recorded_at" => $stored->recordedAt->format(DATE_ATOM),
                'evidence' => \Domain\Admissions\ValueObject\AdmissionEvidence::display(
                    $e->metadata()['admission_evidence'] ?? null
                ),
            ];
        }
        $base = [
            'application_id' => $a->id->value,
            'current_version' => $a->version,
            'through_version' => $page->throughVersion,
            "items" => $items,
            "next_cursor" => $page->nextCursor,
            "history_recorded" => $r["at"] !== null,
            "earlier_history_unknown" => $birth === null,
            "current_status" => $a->status->value,
            "submission" => $submission,
        ];
        if ($source === null || $r["at"] === null) {
            return $base;
        }
        return $base + [
            "decision" => $this->result($r["root"], $r["at"] ?? throw new CorruptHistoryException()),
            "source" => AdmissionDecisionSchema::displaySource($source),
            "recorded_at" => $r["recorded_at"],
        ];
    }
    /**
     * @return array{root:AdmissionDecision,actor:?string,at:?string,recorded_at:?string,
         birth_actor:?string,birth_at:?string,birth_recorded_at:?string,
             submission_fact:?\Domain\Admissions\ValueObject\SubmissionFact,submission_fee:?array,receipt:?array<string,mixed>}
     * @throws TypeException
     */
    private function load(
        AdmissionApplication $a,
        ?EntityId $operation = null,
        ?EntityId $receiptActor = null,
        ?HistoryReadBudget $budget = null,
        ?\Closure $observe = null,
        ?\Closure $revisionArtifact = null,
        ?\Closure $submissionArtifact = null,
    ): array {
        $root = AdmissionDecision::root(new AdmissionDecisionId($a->id->value));
        $budget ??= new HistoryReadBudget(25, 500);
        $matriculationPosition = 0;
        $evidence = [];
        $cursor = null;
        $receipt = null;
        $birthActor = null;
        $birthAt = null;
        $birthRecordedAt = null;
        $submissionFact = null;
        $submissionFee = null;
        $actor = null;
        $at = null;
        $recordedAt = null;
        $observedDecision = null;
        do {
            $page = $budget->page($this->history, $this->stream($a->id), $cursor);
            foreach ($page->events as $stored) {
                $root->acceptHistorical($stored->event);
                $observe?->__invoke($stored, 'admission_decision');
                if ($stored->event instanceof \Domain\Admissions\Event\ApplicationAnswersWereResubmitted) {
                    $p = $stored->event->payload();
                    $ref = $p['revision'];
                    $header = $revisionArtifact?->__invoke(
                        new EntityId($ref['id']),
                        fn (array $candidate) => $this->context->verifyRevision($a, $ref, $candidate),
                    );
                    $this->context->verifyRevision($a, $ref, $header);
                    if (
                        $stored->context->actor?->value !== $ref['submitted_by']
                        || $stored->context->effectiveAt?->format(DATE_ATOM) !== $ref['submitted_at']
                    ) {
                        throw new CorruptHistoryException();
                    }
                    if ($p['decision_id'] === $operation?->value) {
                        if ($ref['submitted_by'] !== $receiptActor?->value) {
                            throw new AccessDeniedException('This resubmission receipt belongs to another actor.');
                        }
                        $receipt = $this->revisionResult($a->id, $p);
                    }
                }
                $withdrawal = $stored->event->metaParam('admission_withdrawal');
                if (
                    $withdrawal !== null && $withdrawal['channel'] === 'applicant'
                    && $stored->context->actor?->value !== $withdrawal['requested_by']
                ) {
                    throw new CorruptHistoryException();
                }
                foreach ($stored->event->metaParam('admission_evidence', []) as $file) {
                    $evidence[$file['id']] = true;
                }
                if ($stored->event instanceof \Domain\Admissions\Event\AdmissionApplicationWasSubmitted) {
                    $submissionFact = \Domain\Admissions\ValueObject\SubmissionFact::fromEvent($stored);
                    $submissionFee = $stored->event->metaParam('service_fee');
                    if ($submissionFee !== null && !is_array($submissionFee)) {
                        throw new CorruptHistoryException();
                    }
                    $birthActor = $stored->context->actor?->value;
                    $birthAt = $stored->context->effectiveAt?->format(DATE_ATOM);
                    $birthRecordedAt = $stored->recordedAt->format(DATE_ATOM);
                }
                if ($stored->event instanceof \Domain\Admissions\Event\AdmissionOfferWasRecorded) {
                    $p = $stored->event->payload();
                    if ($p['operation_id'] === $operation?->value) {
                        if ($stored->context->actor?->value !== $receiptActor?->value) {
                            throw new AccessDeniedException('This offer receipt belongs to another actor.');
                        }
                        $receipt = $this->offerResult(
                            $a->id,
                            $p,
                            $stored->context->effectiveAt?->format(DATE_ATOM) ?? throw new CorruptHistoryException()
                        );
                    }
                }
                if ($stored->event instanceof \Domain\Admissions\Event\AdmissionDecisionWasObserved) {
                    // Validate observation provenance without inventing an original acceptance time.
                    if ($stored->context->actor === null || $stored->context->effectiveAt === null) {
                        throw new CorruptHistoryException();
                    }
                    $observedDecision = $stored->event->payload()['decision_id'];
                }
                if (
                    $stored->event instanceof \Domain\Admissions\Event\AdmissionProgramWasCorrected ||
                    $stored->event instanceof \Domain\Admissions\Event\AdmissionEntryTermWasApproved ||
                    $stored->event instanceof AdmissionWasDecided ||
                    $stored->event instanceof \Domain\Admissions\Event\AdmissionDecisionWasCorrected ||
                    $stored->event instanceof \Domain\Admissions\Event\AdmissionReviewStateWasChanged
                ) {
                    $actor = $stored->context->actor?->value;
                    $at = $stored->context->effectiveAt?->format(DATE_ATOM);
                    $recordedAt = $stored->recordedAt->format(DATE_ATOM);
                    if ($root->decision() === $operation?->value) {
                        if ($actor !== $receiptActor?->value) {
                            throw new AccessDeniedException(
                                "This admissions receipt belongs to another actor.",
                            );
                        }
                        $receipt = $stored->event instanceof \Domain\Admissions\Event\AdmissionProgramWasCorrected
                        ? $this->programResult(
                            $a->id,
                            $stored->event->payload(),
                            $at ?? throw new CorruptHistoryException()
                        )
                        : ($stored->event instanceof \Domain\Admissions\Event\AdmissionEntryTermWasApproved
                        ? $this->entryResult(
                            $a->id,
                            $stored->event->payload(),
                            $at ?? throw new CorruptHistoryException()
                        )
                        : $this->result($root, $at ?? throw new CorruptHistoryException()));
                    }
                }
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
        $facts = $root->application();
        if ($facts !== null) {
            $birth = $root->submission();
            if ($birth !== null) {
                if ($birthActor === null || $birthAt === null || $birthRecordedAt === null) {
                    throw new CorruptHistoryException();
                }
                $original = new AdmissionApplication(
                    $a->id,
                    $a->personId,
                    new EntityId($birth['application']['program_id']),
                    $a->entryTermId,
                    $a->status,
                    $a->version
                );
                $originalActor = new EntityId($birthActor);
                $this->context->verify(
                    $original,
                    $birth,
                    $originalActor,
                    $submissionArtifact?->__invoke(
                        $birth,
                        $originalActor,
                        fn (array $candidate) => $this->context->verify($original, $birth, $originalActor, $candidate),
                    ),
                );
            }
            if (
                ($root->source() === null &&
                ($birth === null ||
                $facts["status"] !== "submitted")) ||
                ($root->source() !== null &&
                $root->decision() !== $observedDecision &&
                    ($actor === null ||
                    $at === null))
            ) {
                throw new CorruptHistoryException();
            }
            if ($birth === null && $root->source() !== null) {
                $this->context->verifyRetained(
                    new AdmissionApplication(
                        $a->id,
                        $a->personId,
                        new EntityId($root->initialProgram() ?? throw new CorruptHistoryException()),
                        $a->entryTermId,
                        $a->status,
                        $a->version
                    ),
                    $root->source(),
                    new EntityId($root->initialEntryTerm() ?? throw new CorruptHistoryException())
                );
            }
            $expected = AdmissionDecisionSchema::facts($a);
            if ($a->status === ApplicationStatus::Matriculated) {
                if ($facts["status"] !== "accepted" || $a->version !== $facts["version"] + 1) {
                    throw new CorruptHistoryException();
                }
                $matriculationPosition = $this->verifyMatriculation($a, $facts["version"], $budget, observe: $observe);
                $expected["status"] = "accepted";
                $expected["version"] = $facts["version"];
            }
            foreach ($expected as $key => $value) {
                if ($facts[$key] !== $value) {
                    throw new CorruptHistoryException();
                }
            }
        }
        if ($facts === null && $a->status === ApplicationStatus::Withdrawn) {
            throw new CorruptHistoryException();
        }
        return [
            "root" => $root,
            "actor" => $actor,
            "at" => $at,
            "recorded_at" => $recordedAt,
            "receipt" => $receipt,
            "birth_actor" => $birthActor,
            "birth_at" => $birthAt,
            "birth_recorded_at" => $birthRecordedAt,
            'submission_fact' => $submissionFact,
            'submission_fee' => $submissionFee,
            'evidence_documents' => $evidence,
            'matriculation_position' => $matriculationPosition,
        ];
    }
    /**
     * @throws TypeException
     */
    private function verifyMatriculation(
        AdmissionApplication $a,
        int $version,
        HistoryReadBudget $budget,
        bool $allowUnrecorded = false,
        ?\Closure $observe = null,
    ): int {
        $root = Matriculation::root(new MatriculationId($a->id->value));
        $page = $budget->page(
            $this->history,
            new StreamReference(new MatriculationId($a->id->value), "matriculation"),
        );
        if ($page->nextCursor !== null || count($page->events) > 2) {
            throw new CorruptHistoryException();
        }
        foreach ($page->events as $stored) {
            $root->acceptHistorical($stored->event);
            $observe?->__invoke($stored, 'matriculation');
        }
        $f = $root->facts();
        if ($f === null && $allowUnrecorded && $root->playhead() === 0) {
            return 0;
        }
        if (
            $f === null ||
            $f["accepted_version"] !== $version ||
            $f["person_id"] !== $a->personId->value ||
            $f["program_id"] !== $a->programId->value ||
            $f["entry_term_id"] !== $a->entryTermId->value
        ) {
            throw new CorruptHistoryException();
        }
        return $root->playhead();
    }
    private function closeDecisionReviews(EntityId $application, \DateTimeImmutable $at): void
    {
        $this->decisionReviews->supersede(
            $application,
            $at->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
        );
    }
    /** @return array<string,mixed> */
    private function result(AdmissionDecision $root, string $at): array
    {
        $a = $root->application() ?? throw new CorruptHistoryException();
        return [
            "application_id" => $a["id"],
            "decision_id" => $root->decision(),
            "status" => $a["status"],
            "version" => $a["version"],
            "effective_at" => $at,
        ];
    }
    /**
     * @throws TypeException
     */
    private function stream(EntityId $id): StreamReference
    {
        return new StreamReference(new AdmissionDecisionId($id->value), "admission_decision");
    }
}
