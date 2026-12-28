<?php

declare(strict_types=1);

namespace Domain\Advising\Service;

use DateTimeZone;
use Domain\Access\Repository\AccessRepository;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Advising\AdvisingCheckIn;
use Domain\Advising\Repository\AdvisingCheckInRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Person\Repository\PersonProfileRepository;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Repository\StudentRecordRepository;
use Domain\Student\Service\StudentPrimaryProgramLedger;
use Domain\Student\Service\StudentProgramStatusLedger;

use function Codefy\Framework\Helpers\trans;

/** Private operational follow-up with disposable owner notices; no academic or appointment decisions. */
final readonly class AdvisingCheckInService
{
    public function __construct(
        private AdvisingCheckInRepository $records,
        private AdmissionsRepository $admissions,
        private StudentRecordRepository $students,
        private PersonProfileRepository $people,
        private StudentProgramStatusLedger $programs,
        private StudentPrimaryProgramLedger $primary,
        private AdvisorProgressAccess $advisors,
        private StudentAccess $access,
        private AccessRepository $roles,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private AdvisingCheckInNotifications $notifications,
    ) {
    }

    private function authorize(
        EntityId $student,
        EntityId $pursuit,
        string $channel,
        ?EntityId $expected = null,
    ): EntityId {
        $actor = $this->access->authenticatedUserId();
        if ($expected !== null && $actor->value !== $expected->value) {
            throw new AccessDeniedException();
        }
        if ($channel === "owner") {
            if ($this->owner($student)?->value !== $actor->value) {
                throw new AccessDeniedException();
            }
        } else {
            $this->access->requirePermission("sis:advising:checkin");
            $authorized = match ($channel) {
                "staff" => $this->access->requirePermission("sis:student:read"),
                "advisor" => $this->advisors->requireAdvisor($student, $pursuit),
                default => throw new AccessDeniedException(),
            };
            if ($authorized->value !== $actor->value) {
                throw new AccessDeniedException();
            }
        }
        if ($actor->value !== $this->access->authenticatedUserId()->value) {
            throw new AccessDeniedException();
        }
        return $actor;
    }

    private function owner(EntityId $student): ?EntityId
    {
        return $this->admissions->person(
            $this->admissions->student($student)->personId,
        )->ownerUserId;
    }

    private function scope(EntityId $student, EntityId $pursuit): bool
    {
        $s = $this->admissions->student($student);
        $p = $this->students->assignment($pursuit);
        if ($p->studentId->value !== $student->value) {
            throw new RecordNotFoundException("Student program not found.");
        }
        $budget = new HistoryReadBudget();
        $this->programs->verify($p, $budget);
        $primary = $this->primary->documentContext($s, $budget);
        return $s->active &&
        $p->status === "active" &&
        $primary["assignment_id"] === $pursuit->value;
    }

    private function lock(EntityId $student): void
    {
        $this->roles->lock();
        $this->people->lock($this->admissions->student($student)->personId);
        $this->students->lock($student);
    }

    /**
     * The owner's own check-ins awaiting their reply for one pursuit, for the portal's next steps: due date only,
     * never the advisor's next step text, private note or replies. First page only; nothing is recorded, because
     * the summary repeats what the owner's check-in list already shows them.
     *
     * @return list<array{id:string,due_on:?string}>
     */
    public function ownerAwaitingReply(EntityId $student, EntityId $pursuit): array
    {
        $actor = $this->authorize($student, $pursuit, 'owner');
        if ($this->students->assignment($pursuit)->studentId->value !== $student->value) {
            throw new RecordNotFoundException('Student program not found.');
        }
        $items = [];
        foreach (array_slice($this->records->page($student, $pursuit, $actor, false, null), 0, 10) as $row) {
            $data = $row->facts();
            if ($data['owner_user_id'] !== $actor->value) {
                throw new AccessDeniedException();
            }
            if ($data['status'] === 'open') {
                $items[] = ['id' => $data['id'], 'due_on' => $data['due_on'] ?? null];
            }
        }
        $this->authorize($student, $pursuit, 'owner', $actor);
        return $items;
    }

    public function listing(
        EntityId $student,
        EntityId $pursuit,
        string $channel,
        bool $finished = false,
        ?EntityId $after = null,
        ?EntityId $selected = null,
    ): array {
        $actor = $this->authorize($student, $pursuit, $channel);
        return $this->transactions->run(function () use (
            $actor,
            $student,
            $pursuit,
            $channel,
            $finished,
            $after,
            $selected,
        ): array {
            $current = $this->scope($student, $pursuit);
            $owner = $this->owner($student);
            $page = fn(): array => $this->records->page(
                $student,
                $pursuit,
                $channel === "owner" ? $actor : null,
                $finished,
                $after,
            );
            $rows = $selected === null ? $page() : [$this->records->find($student, $pursuit, $selected)
                ?? throw new RecordNotFoundException(\Codefy\Framework\Helpers\trans('Advising check-in not found.'))];
            if ($selected !== null && $channel === 'owner' && $rows[0]->facts()['owner_user_id'] !== $actor->value) {
                throw new AccessDeniedException();
            }
            $items = array_slice($rows, 0, 10);
            $this->audit->record($actor, "advising.checkins_read", $student);
            if ($selected !== null) {
                $this->verifyStored($rows[0]);
            } else {
                $facts = static fn(AdvisingCheckIn $row): array => $row->facts();
                if (array_map($facts, $rows) !== array_map($facts, $page())) {
                    throw new ConcurrentModificationException(\Codefy\Framework\Helpers\trans(
                        'The advising check-in list changed. Refresh check-ins.'
                    ));
                }
            }
            $this->authorize($student, $pursuit, $channel, $actor);
            if (
                $owner?->value !== $this->owner($student)?->value ||
                $current !== $this->scope($student, $pursuit)
            ) {
                throw new ConcurrentModificationException(
                    "Student context changed. Refresh advising check-ins.",
                );
            }
            return [
                "student_id" => $student->value,
                "pursuit_id" => $pursuit->value,
                "finished" => $finished,
                "after" => $after?->value,
                "selected_id" => $selected?->value,
                "items" => array_map(
                    static fn(AdvisingCheckIn $item): array => $item->view(
                        $channel === "owner",
                        $item->facts()["owner_user_id"] !== $owner?->value,
                    ),
                    $items,
                ),
                "next_after" => count($rows) > 10 ? end($items)->facts()["id"] : null,
                "new_id" => EntityId::generate()->value,
                "can_record" => $selected === null && $channel !== "owner" && $current && $owner !== null,
                // Shown on the finished page so a gap left by approved retention deletion is explained.
                "retention_removed" => $finished && $this->records->removedUnderRetention($student),
                "today" => $this->clock->now()->format("Y-m-d"),
            ];
        });
    }

    public function record(
        EntityId $student,
        EntityId $pursuit,
        string $channel,
        EntityId $id,
        string $heldOn,
        ?string $dueOn,
        #[\SensitiveParameter] string $nextStep,
        #[\SensitiveParameter] string $privateNote,
    ): array {
        return $this->recording($student, $pursuit, $channel, $id, $heldOn, $dueOn, $nextStep, $privateNote, false);
    }

    /** The result an accepted check-in returned, read under the recording's own checks; records nothing. */
    public function recorded(
        EntityId $student,
        EntityId $pursuit,
        string $channel,
        EntityId $id,
        string $heldOn,
        ?string $dueOn,
        #[\SensitiveParameter] string $nextStep,
        #[\SensitiveParameter] string $privateNote,
    ): array {
        return $this->recording($student, $pursuit, $channel, $id, $heldOn, $dueOn, $nextStep, $privateNote, true);
    }

    private function recording(
        EntityId $student,
        EntityId $pursuit,
        string $channel,
        EntityId $id,
        string $heldOn,
        ?string $dueOn,
        #[\SensitiveParameter] string $nextStep,
        #[\SensitiveParameter] string $privateNote,
        bool $replay,
    ): array {
        if (!in_array($channel, ["staff", "advisor"], true)) {
            throw new AccessDeniedException();
        }
        $actor = $this->authorize($student, $pursuit, $channel);
        return $this->transactions->run(function () use (
            $student,
            $pursuit,
            $channel,
            $actor,
            $id,
            $heldOn,
            $dueOn,
            $nextStep,
            $privateNote,
            $replay,
        ): array {
            $this->lock($student);
            $this->authorize($student, $pursuit, $channel, $actor);
            $current = $this->scope($student, $pursuit);
            $owner = $this->owner($student) ?? throw new AccessDeniedException();
            $candidate = AdvisingCheckIn::create(
                $id,
                $student,
                $pursuit,
                $owner,
                $actor,
                $heldOn,
                $dueOn,
                $privateNote,
                $nextStep,
                $this->now(),
            );
            $intent = $candidate->intent("record", 0, $nextStep);
            $old = $this->records->find($student, $pursuit, $id);
            if ($old !== null) {
                $result = $old->retry("record", $actor, $intent);
            } elseif ($replay) {
                throw new RecordNotFoundException(trans('Saved check-in action not found.'));
            } else {
                if (!$current || $heldOn > $this->clock->now()->format("Y-m-d")) {
                    throw new ValidationException([
                        [
                            "field" => "held_on",
                            "message" =>
                                "Use the active primary pursuit and a check-in dated today or earlier.",
                        ],
                    ]);
                }
                if ($this->records->activeCount($student, $pursuit) >= 20) {
                    throw new ConcurrentModificationException(
                        "Review and resolve existing follow-up before recording another check-in (20 active maximum).",
                    );
                }
                $this->records->save($candidate, null);
                $notification = $this->notifications->record($candidate, $actor, 'record');
                $this->audit->record($actor, "advising.checkin_recorded", $id);
                $this->verifyStored($candidate);
                $this->notifications->verify($candidate, $notification);
                $result = $candidate->retry("record", $actor, $intent);
            }
            $this->authorize($student, $pursuit, $channel, $actor);
            if (
                $owner->value !== $this->owner($student)?->value ||
                $current !== $this->scope($student, $pursuit)
            ) {
                throw new ConcurrentModificationException(
                    "Student context changed. Refresh advising check-ins.",
                );
            }
            return $result;
        });
    }

    public function act(
        EntityId $student,
        EntityId $pursuit,
        string $channel,
        EntityId $id,
        string $action,
        int $version,
        #[\SensitiveParameter] string $message,
    ): array {
        return $this->acting($student, $pursuit, $channel, $id, $action, $version, $message, false);
    }

    /** The result an accepted check-in action returned, read under the action's own checks; records nothing. */
    public function acted(
        EntityId $student,
        EntityId $pursuit,
        string $channel,
        EntityId $id,
        string $action,
        int $version,
        #[\SensitiveParameter] string $message,
    ): array {
        return $this->acting($student, $pursuit, $channel, $id, $action, $version, $message, true);
    }

    private function acting(
        EntityId $student,
        EntityId $pursuit,
        string $channel,
        EntityId $id,
        string $action,
        int $version,
        #[\SensitiveParameter] string $message,
        bool $replay,
    ): array {
        $actor = $this->authorize($student, $pursuit, $channel);
        if (
            ($channel === "owner" && $action !== "respond") ||
            ($channel !== "owner" && !in_array($action, ["close", "cancel"], true))
        ) {
            throw new AccessDeniedException();
        }
        return $this->transactions->run(function () use (
            $student,
            $pursuit,
            $channel,
            $id,
            $actor,
            $action,
            $version,
            $message,
            $replay,
        ): array {
            $this->lock($student);
            $this->authorize($student, $pursuit, $channel, $actor);
            $this->scope($student, $pursuit);
            $owner = $this->owner($student);
            $item =
                $this->records->find($student, $pursuit, $id) ??
                throw new RecordNotFoundException("Advising check-in not found.");
            if (
                $item->facts()["owner_user_id"] !== $owner?->value &&
                ($channel === "owner" || $action !== "cancel")
            ) {
                throw new AccessDeniedException(
                    "This check-in belongs to an earlier account link. Staff must cancel it.",
                );
            }
            $intent = $item->intent($action, $version, $message);
            if (($result = $item->retry($action, $actor, $intent)) === null) {
                if ($replay) {
                    throw new RecordNotFoundException(trans('Saved check-in action not found.'));
                }
                $result = $item->change($action, $actor, $version, $message, $this->now());
                $this->records->save($item, $version);
                $notification = $this->notifications->record($item, $actor, $action);
                $this->audit->record($actor, "advising.checkin_" . $action, $id);
                $this->verifyStored($item);
                $this->notifications->verify($item, $notification);
            }
            $this->authorize($student, $pursuit, $channel, $actor);
            if ($owner?->value !== $this->owner($student)?->value) {
                throw new ConcurrentModificationException(
                    "Student account changed. Refresh advising check-ins.",
                );
            }
            return $result;
        });
    }

    public function receipt(
        EntityId $student,
        EntityId $pursuit,
        string $channel,
        EntityId $id,
        string $action,
        #[\SensitiveParameter] ?array $submission = null,
        bool $compare = false,
    ): array {
        $actor = $this->authorize($student, $pursuit, $channel);
        $missing = static fn() => new RecordNotFoundException(
            \Codefy\Framework\Helpers\trans('Saved check-in action not found.')
        );
        if (!in_array($action, $channel === 'owner' ? ['respond'] : ['record', 'close', 'cancel'], true)) {
            throw $missing();
        }
        return $this->transactions->run(function () use (
            $student,
            $pursuit,
            $channel,
            $id,
            $action,
            $submission,
            $compare,
            $actor,
            $missing
        ): array {
            $this->lock($student);
            $this->authorize($student, $pursuit, $channel, $actor);
            $scope = $this->scope($student, $pursuit);
            $owner = $this->owner($student);
            $item = $this->records->find($student, $pursuit, $id) ?? throw $missing();
            $facts = $item->facts();
            $receipt = $facts['receipts'][$action] ?? null;
            if ($receipt === null || $receipt['actor_id'] !== $actor->value) {
                throw $missing();
            }
            if ($action !== 'cancel' && $owner?->value !== $facts['owner_user_id']) {
                throw new AccessDeniedException();
            }
            if ($submission !== null) {
                $intent = $action === 'record' ? AdvisingCheckIn::create(
                    $id,
                    $student,
                    $pursuit,
                    $owner ?? throw new AccessDeniedException(),
                    $actor,
                    $submission['held_on'],
                    $submission['due_on'],
                    $submission['private_note'],
                    $submission['next_step'],
                    $facts['created_at'],
                )->intent('record', 0, $submission['next_step'])
                    : $item->intent($action, $submission['version'], $submission['message']);
                $item->retry($action, $actor, $intent);
            }
            $this->audit->record($actor, 'advising.checkin_receipt_read', $id);
            $this->verifyStored($item);
            $this->authorize($student, $pursuit, $channel, $actor);
            if ($scope !== $this->scope($student, $pursuit) || $owner?->value !== $this->owner($student)?->value) {
                throw new ConcurrentModificationException(
                    \Codefy\Framework\Helpers\trans('Student context changed. Refresh advising check-ins.')
                );
            }
            $result = $receipt['result'] + [
                'action' => $action,
                'recorded_at' => match ($action) {
                    'record' => $facts['created_at'],
                    'respond' => $facts['responded_at'],
                    default => $facts['resolved_at'],
                },
            ];
            if ($compare) {
                $result['current'] = [
                    'student_id' => $student->value,
                    'pursuit_id' => $pursuit->value,
                    'id' => $id->value,
                    'status' => $facts['status'],
                    'version' => $facts['version'],
                    'updated_at' => $facts['resolved_at'] ?? $facts['responded_at'] ?? $facts['created_at'],
                ];
            }
            return $result;
        });
    }

    private function now(): string
    {
        return $this->clock->now()->setTimezone(new DateTimeZone("UTC"))->format("Y-m-d\TH:i:s\Z");
    }

    private function verifyStored(AdvisingCheckIn $item): void
    {
        $facts = $item->facts();
        if (
            $this->records->find(
                new EntityId($facts['student_id']),
                new EntityId($facts['pursuit_id']),
                new EntityId($facts['id'])
            )?->facts() !== $facts
        ) {
            throw new ConcurrentModificationException(\Codefy\Framework\Helpers\trans(
                'The advising check-in changed before completion. Refresh check-ins.'
            ));
        }
    }
}
