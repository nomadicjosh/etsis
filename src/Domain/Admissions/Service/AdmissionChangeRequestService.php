<?php

declare(strict_types=1);

namespace Domain\Admissions\Service;

use DateTimeZone;
use Domain\Access\Repository\AccessRepository;
use Domain\Admissions\AdmissionApplication;
use Domain\Admissions\AdmissionChangeRequest;
use Domain\Admissions\Enum\ApplicationStatus;
use Domain\Admissions\Event\AdmissionApplicationWasSubmitted;
use Domain\Admissions\Repository\AdmissionChangeRequestRepository;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Admissions\Repository\AdmissionUpdatesRepository;
use Domain\Admissions\ValueObject\AdmissionDecisionSchema;
use Domain\Audit\Repository\AuditTrail;
use Domain\ServiceFee\Service\FeeClearance;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** Encrypted applicant follow-ups. Formal target and answer writers retain their independent authority. */
final readonly class AdmissionChangeRequestService
{
    public function __construct(
        private AdmissionChangeRequestRepository $requests,
        private AdmissionsRepository $admissions,
        private AdmissionDecisionLedger $history,
        private StudentAccess $access,
        private AccessRepository $roles,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private AdmissionUpdatesRepository $updates,
        private FeeClearance $fees,
    ) {
    }

    private function authorize(
        EntityId $id,
        EntityId $actor,
        bool $mine,
    ): AdmissionApplication {
        if (
            $this->access->authenticatedUserId()->value !== $actor->value ||
            (!$mine &&
                $this->access->requirePermission("sis:admissions:manage")
                    ->value !== $actor->value)
        ) {
            throw new AccessDeniedException();
        }
        $a = $this->admissions->application($id);
        $person = $this->admissions->person($a->personId);
        if (
            ($mine && $person->ownerUserId?->value !== $actor->value) ||
            (!$mine &&
                $person->ownerUserId !== null &&
                $this->roles->isSuper($person->ownerUserId->value) &&
                !$this->roles->isSuper($actor->value))
        ) {
            throw new AccessDeniedException();
        }
        return $a;
    }

    private function stamp(AdmissionApplication $a): array
    {
        return [
            AdmissionDecisionSchema::facts($a),
            $this->admissions->person($a->personId)->ownerUserId?->value,
        ];
    }

    private function boundary(
        AdmissionApplication $a,
        HistoryReadBudget $budget,
        ?EntityId $feeOwner,
    ): array {
        $reference = $submission = null;
        $observe = static function (StoredEvent $stored) use (&$reference, &$submission): void {
            if ($stored->event instanceof AdmissionApplicationWasSubmitted) {
                $reference = $stored->event->metaParam('service_fee');
                $submission = $stored->event->payload()['application'];
            }
        };
        $source = $this->history->inspect($a, $budget, $feeOwner === null ? null : $observe);
        // Replays reconstruct value objects; compare their stable source identity, not PHP object identity.
        return [
            "application" => $this->stamp($a),
            "decision" => $source["decision_position"],
            "matriculation" => $source["matriculation_position"],
            "earlier_history_unknown" => $source["earlier_history_unknown"],
            "submission" => $source["submission_fact"]?->event->value,
            'has_application_fee' => $feeOwner !== null
                && $this->fees->applicationFeeId($a, $feeOwner, $reference, $submission) !== null,
            'outcome_topic' => match ($a->status) {
                ApplicationStatus::Rejected => $source['recorded_outcome'] ? 'decision' : null,
                ApplicationStatus::Withdrawn => $source['recorded_outcome'] ? 'withdrawal' : null,
                ApplicationStatus::Matriculated => $source['matriculation_position'] > 0 ? 'matriculation' : null,
                default => null,
            },
            "form_submission" => $source["submission_fact"]?->channel === "form",
        ];
    }

    private function recordAccess(
        AdmissionChangeRequest $request,
        AdmissionApplication $a,
        EntityId $actor,
        bool $mine,
    ): void {
        $f = $request->facts();
        if (
            $f["application_id"] !== $a->id->value ||
            $f["person_id"] !== $a->personId->value ||
            ($mine && $f["owner_user_id"] !== $actor->value) ||
            (!$mine &&
                $this->roles->isSuper($f["owner_user_id"]) &&
                !$this->roles->isSuper($actor->value))
        ) {
            throw new AccessDeniedException();
        }
    }

    /** @param callable(AdmissionApplication, EntityId, bool, bool, ?string): array $work */
    private function run(EntityId $id, bool $mine, callable $work, bool $checkFee = false): array
    {
        $actor = $this->access->authenticatedUserId();
        $route = $this->authorize($id, $actor, $mine);
        return $this->transactions->run(function () use (
            $id,
            $mine,
            $actor,
            $route,
            $work,
            $checkFee,
        ): array {
            if (!$mine) {
                $this->roles->lock();
            }
            $this->admissions->lockPerson($route->personId);
            $this->admissions->lockApplication($id);
            $a = $this->authorize($id, $actor, $mine);
            if ($route->personId->value !== $a->personId->value) {
                throw new ConcurrentModificationException(
                    trans("Refresh the application before continuing."),
                );
            }
            $budget = new HistoryReadBudget(
                maximumEvents: 2000,
                maximumBytes: 4_194_304,
                maximumMilliseconds: 5000,
            );
            $feeOwner = $mine && $checkFee ? $actor : null;
            $boundary = $this->boundary($a, $budget, $feeOwner);
            $result = $work(
                $a,
                $actor,
                $boundary['form_submission'],
                $boundary['has_application_fee'],
                $boundary['outcome_topic'],
            );
            $current = $this->authorize($id, $actor, $mine);
            if ($boundary !== $this->boundary($current, $budget, $feeOwner)) {
                throw new ConcurrentModificationException(
                    trans("Refresh the application before continuing."),
                );
            }
            $budget->checkTime();
            return $result;
        });
    }

    public function listing(
        EntityId $application,
        bool $mine,
        bool $finished = false,
        ?EntityId $after = null,
        bool $repliesOnly = false,
    ): array {
        if ($repliesOnly && (!$mine || !$finished)) {
            throw new ValidationException([[
                'field' => 'replies_only',
                'message' => trans('Choose closed requests to review your admissions replies.'),
            ]]);
        }
        return $this->run($application, $mine, function (
            AdmissionApplication $a,
            EntityId $actor,
            bool $formSubmission,
            bool $hasApplicationFee,
            ?string $outcomeTopic,
        ) use (
            $mine,
            $finished,
            $after,
            $repliesOnly,
        ): array {
            $areas = AdmissionChangeRequest::areas($formSubmission, $hasApplicationFee);
            if ($outcomeTopic !== null) {
                $areas[] = $outcomeTopic;
            }
            if ($a->status === ApplicationStatus::Submitted) {
                $areas = array_values(array_diff($areas, ['offer']));
            }
            $requestableAreas = $this->requestableAreas($a, $mine, $areas);
            $rows = $this->requests->page(
                $a->id,
                $mine ? $actor : null,
                $finished,
                $after,
                $repliesOnly,
            );
            foreach ($rows as $record) {
                $this->recordAccess($record, $a, $actor, $mine);
            }
            $owner = $this->admissions->person($a->personId)->ownerUserId;
            $items = array_slice($rows, 0, 10);
            $this->audit->record(
                $actor,
                "admissions.change_requests_read",
                $a->id,
            );
            $currentRows = $this->requests->page(
                $a->id,
                $mine ? $actor : null,
                $finished,
                $after,
                $repliesOnly,
            );
            foreach ($currentRows as $record) {
                $this->recordAccess($record, $a, $actor, $mine);
            }
            if (
                $requestableAreas !== $this->requestableAreas($a, $mine, $areas) ||
                array_map(
                    static fn(AdmissionChangeRequest $r): array => $r->facts(),
                    $rows,
                ) !==
                array_map(
                    static fn(AdmissionChangeRequest $r): array => $r->facts(),
                    $currentRows,
                )
            ) {
                throw new ConcurrentModificationException(
                    trans("Refresh this follow-up before responding."),
                );
            }
            return [
                'application_id' => $a->id->value,
                'channel' => $mine ? 'owner' : 'staff',
                'finished' => $finished,
                'replies_only' => $repliesOnly,
                'after' => $after?->value,
                "items" => array_map(
                    static fn(AdmissionChangeRequest $r): array => $r->view(
                        $a->version,
                        $r->facts()["owner_user_id"] !== $owner?->value,
                    ),
                    $items,
                ),
                "next_after" =>
                    count($rows) > 10 ? end($items)->facts()["id"] : null,
                "application_revision" => $a->version,
                "application_status" => $a->status->value,
                "areas" => $areas,
                "requestable_areas" => $requestableAreas,
                "new_id" => EntityId::generate()->value,
            ];
        }, checkFee: $mine);
    }

    private function requestableAreas(AdmissionApplication $application, bool $mine, array $areas): array
    {
        if (
            !$mine ||
            $this->requests->count($application->id) >= 100
        ) {
            return [];
        }

        return array_values(array_filter(
            $areas,
            fn(string $area): bool => $this->allowsNewRequest($application, $area)
                && !$this->requests->pending($application->id, $area),
        ));
    }

    private function allowsNewRequest(AdmissionApplication $application, string $area): bool
    {
        return match ($application->status) {
            ApplicationStatus::Submitted => !in_array(
                $area,
                ['offer', 'decision', 'withdrawal', 'matriculation'],
                true,
            ),
            ApplicationStatus::Accepted => in_array($area, ['entry_term', 'offer', 'fee'], true),
            ApplicationStatus::Rejected => in_array($area, ['fee', 'decision'], true),
            ApplicationStatus::Withdrawn => in_array($area, ['fee', 'withdrawal'], true),
            ApplicationStatus::Matriculated => in_array($area, ['fee', 'matriculation'], true),
        };
    }

    public function thread(EntityId $application, EntityId $id, bool $mine): array
    {
        return $this->run($application, $mine, function (
            AdmissionApplication $a,
            EntityId $actor,
        ) use (
            $id,
            $mine,
        ): array {
            $record = $this->requests->find($a->id, $id);
            if ($record === null) {
                throw new AccessDeniedException();
            }
            $this->recordAccess($record, $a, $actor, $mine);
            $facts = $record->facts();
            $action = $mine ? 'request' : 'close';
            if (($facts['receipts'][$action]['actor_id'] ?? null) !== $actor->value) {
                throw new AccessDeniedException();
            }
            $owner = $this->admissions->person($a->personId)->ownerUserId;
            $this->audit->record($actor, 'admissions.change_thread_read', $id);
            $current = $this->requests->find($a->id, $id);
            if ($current?->facts() !== $facts) {
                throw new ConcurrentModificationException(trans('Refresh this follow-up before continuing.'));
            }
            $this->recordAccess($current, $a, $actor, $mine);
            return [
                'application_id' => $a->id->value,
                'channel' => $mine ? 'owner' : 'staff',
                'item' => $current->view($a->version, $facts['owner_user_id'] !== $owner?->value),
            ];
        });
    }

    public function receipts(
        EntityId $application,
        EntityId $id,
        bool $mine,
        #[\SensitiveParameter] ?array $expected = null,
    ): array {
        return $this->run($application, $mine, function (
            AdmissionApplication $a,
            EntityId $actor,
        ) use (
            $id,
            $mine,
            $expected,
        ): array {
            $record = $this->requests->find($a->id, $id);
            if ($record === null) {
                return ['items' => []];
            }
            $this->recordAccess($record, $a, $actor, $mine);
            $facts = $record->facts();
            $items = [];
            foreach ($mine ? ['request', 'cancel'] : ['close'] as $action) {
                $receipt = $facts['receipts'][$action] ?? null;
                if ($receipt === null || $receipt['actor_id'] !== $actor->value) {
                    continue;
                }
                if ($expected !== null) {
                    if (
                        ($expected['action'] ?? null) !== $action
                        || ($action === 'request' && ($expected['area'] ?? null) !== $facts['area'])
                        || !is_string($expected['message'] ?? null)
                        || !is_int($expected['application_revision'] ?? null)
                        || ($action !== 'request' && !is_int($expected['version'] ?? null))
                    ) {
                        continue;
                    }
                    $intent = $record->intent(
                        $action,
                        $action === 'request' ? 0 : $expected['version'],
                        $expected['application_revision'],
                        $expected['message'],
                    );
                    if (!hash_equals($receipt['intent'], $intent)) {
                        continue;
                    }
                }
                $items[] = [
                    'application_id' => $a->id->value,
                    'request_id' => $id->value,
                    'status' => $receipt['result']['status'],
                    'area' => $facts['area'],
                    'at' => $action === 'request' ? $facts['created_at'] : $facts['resolved_at'],
                ];
            }
            if ($items !== []) {
                $this->audit->record($actor, 'admissions.change_receipt_read', $id);
                if ($this->requests->find($a->id, $id)?->facts() !== $facts) {
                    throw new ConcurrentModificationException(trans('Refresh this follow-up before continuing.'));
                }
            }
            return ['items' => $items] + ($expected === null && $items !== [] ? [
                'current' => ['status' => $facts['status'], 'version' => $facts['version']],
            ] : []);
        });
    }

    public function request(
        EntityId $application,
        EntityId $id,
        string $area,
        #[\SensitiveParameter] string $message,
        int $revision,
    ): array {
        return $this->run($application, true, function (
            AdmissionApplication $a,
            EntityId $actor,
            bool $formSubmission,
            bool $hasApplicationFee,
            ?string $outcomeTopic,
        ) use (
            $id,
            $area,
            $message,
            $revision
): array {
            $old = $this->requests->find($a->id, $id);
            if ($old !== null) {
                $this->recordAccess($old, $a, $actor, true);
                if ($old->facts()["area"] !== $area) {
                    throw new ConcurrentModificationException(
                        trans("This request reference was already used."),
                    );
                }
                return $old->retry(
                    "request",
                    $actor,
                    $old->intent("request", 0, $revision, $message),
                ) ??
                    throw new \LogicException(
                        "A retained request must have its original receipt.",
                    );
            }
            if (
                ($area === 'fee' && !$hasApplicationFee) ||
                (in_array($area, ['decision', 'withdrawal', 'matriculation'], true) && $area !== $outcomeTopic) ||
                !$this->allowsNewRequest($a, $area) ||
                $revision !== $a->version
            ) {
                throw new ConcurrentModificationException(
                    trans(
                        "Refresh the application to check which requests are available at this stage.",
                    ),
                );
            }
            $candidate = AdmissionChangeRequest::create(
                $id,
                $a->id,
                $a->personId,
                $actor,
                $revision,
                $area,
                $message,
                $this->now(),
            );
            if ($area === "answers" && !$formSubmission) {
                throw new ValidationException([
                    [
                        "field" => "area",
                        "message" => trans(
                            "This application has no recorded form submission. "
                            . "Contact admissions about answer corrections.",
                        ),
                    ],
                ]);
            }
            if (
                $this->requests->pending($a->id, $area) ||
                $this->requests->count($a->id) >= 100
            ) {
                throw new ConcurrentModificationException(
                    trans(
                        "Review existing follow-ups or contact the admissions office before adding another.",
                    ),
                );
            }
            $this->requests->save($candidate, null);
            $this->audit->record($actor, "admissions.change_requested", $id);
            if (
                $this->requests->find($a->id, $id)?->facts() !==
                $candidate->facts()
            ) {
                throw new CorruptHistoryException();
            }
            return $candidate->retry(
                "request",
                $actor,
                $candidate->intent("request", 0, $revision, $message),
            );
        }, checkFee: $area === 'fee');
    }

    /**
     * The accepted result of this actor's own request, cancellation or closure, matched by the exact
     * submission: the same confirmation request() or finish() returns when it is retried. Records nothing.
     *
     * @return array<string,mixed>
     */
    public function outcome(
        EntityId $application,
        EntityId $id,
        bool $mine,
        string $action,
        int $version,
        int $revision,
        #[\SensitiveParameter] string $message,
        ?string $area = null,
    ): array {
        if ($action !== ($mine ? ($area === null ? 'cancel' : 'request') : 'close')) {
            throw new AccessDeniedException();
        }
        return $this->run($application, $mine, function (
            AdmissionApplication $a,
            EntityId $actor,
        ) use (
            $id,
            $mine,
            $action,
            $version,
            $revision,
            $message,
            $area,
        ): array {
            $record = $this->requests->find($a->id, $id)
                ?? throw new RecordNotFoundException(trans('Application follow-up not found.'));
            $this->recordAccess($record, $a, $actor, $mine);
            if ($action === 'request' && $record->facts()['area'] !== $area) {
                throw new RecordNotFoundException(trans('Application follow-up not found.'));
            }
            return $record->retry(
                $action,
                $actor,
                $record->intent($action, $action === 'request' ? 0 : $version, $revision, $message),
            ) ?? throw new RecordNotFoundException(trans('Application follow-up not found.'));
        }, checkFee: $area === 'fee');
    }

    public function finish(
        EntityId $application,
        EntityId $id,
        bool $mine,
        int $version,
        int $revision,
        #[\SensitiveParameter] string $message,
    ): array {
        return $this->run($application, $mine, function (
            AdmissionApplication $a,
            EntityId $actor,
        ) use (
            $id,
            $mine,
            $version,
            $revision,
            $message
): array {
            $record =
                $this->requests->find($a->id, $id) ??
                throw new RecordNotFoundException(
                    trans("Application follow-up not found."),
                );
            $this->recordAccess($record, $a, $actor, $mine);
            $action = $mine ? "cancel" : "close";
            $intent = $record->intent($action, $version, $revision, $message);
            if (
                ($accepted = $record->retry($action, $actor, $intent)) !== null
            ) {
                return $accepted;
            }
            if ($revision !== $a->version) {
                throw new ConcurrentModificationException(
                    trans("Refresh the application before continuing."),
                );
            }
            $result = $record->finish(
                $action,
                $actor,
                $version,
                $revision,
                $message,
                $this->now(),
            );
            $this->requests->save($record, $version);
            if (
                !$mine &&
                $record->facts()["owner_user_id"] ===
                    $this->admissions->person($a->personId)->ownerUserId?->value
            ) {
                $this->updates->record(
                    $a->id,
                    new EntityId($record->facts()["owner_user_id"]),
                    $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z'),
                );
            }
            $this->audit->record(
                $actor,
                "admissions.change_request_" . $action,
                $id,
            );
            if (
                $this->requests->find($a->id, $id)?->facts() !==
                $record->facts()
            ) {
                throw new CorruptHistoryException();
            }
            $this->recordAccess($record, $a, $actor, $mine);
            return $result;
        });
    }

    private function now(): string
    {
        return $this->clock
            ->now()
            ->setTimezone(new DateTimeZone("UTC"))
            ->format("Y-m-d\TH:i:s\Z");
    }
}
