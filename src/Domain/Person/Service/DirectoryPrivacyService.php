<?php

declare(strict_types=1);

namespace Domain\Person\Service;

use DateTimeImmutable;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Person\DirectoryPrivacy;
use Domain\Person\Event\DirectoryPrivacyWasChosen;
use Domain\Person\Person;
use Domain\Person\Repository\PersonAccountRepository;
use Domain\Person\Repository\PersonProfileRepository;
use Domain\Person\ValueObject\DirectoryPrivacyChoice;
use Domain\Person\ValueObject\ProfileFacts;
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
use Domain\Student\Service\RestrictionLedger;

use function Codefy\Framework\Helpers\trans;

/** Owner-only entry point. Administrator authority cannot make a student's personal election. */
final readonly class DirectoryPrivacyService
{
    public function __construct(
        private PersonAccountRepository $accounts,
        private AdmissionsRepository $records,
        private PersonProfileRepository $people,
        private StudentRecordRepository $students,
        private ProfileLedger $profiles,
        private RestrictionLedger $restrictions,
        private DirectoryPrivacyLedger $choices,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {
    }

    public function view(): array
    {
        $actor = $this->access->authenticatedUserId();
        return $this->transactions->run(function () use ($actor): array {
            [$person, $student] = $this->lockedOwner($actor);
            $budget = $this->budget();
            $core = $this->profiles->coreReference($person, $budget);
            $on = $this->clock->now();
            $legacy = $this->restrictions->directorySnapshot($person->id, $on, $budget);
            $root = $this->choices->load($person->id, $budget);
            $this->audit->record($actor, 'student.directory_privacy_owner_read', $student);
            $this->verify($actor, $person, $student, $core, $legacy, $root, $on, $budget);
            return [
                'person_id' => $person->id->value, 'student_id' => $student->value,
                'identity_version' => $person->identityVersion, 'version' => $root->playhead(),
                'operation_id' => EntityId::generate()->value,
                'choice' => $root->online()?->event->payload()['action'] ?? 'none_recorded',
                'effective_at' => $root->online()?->context->effectiveAt?->format(DATE_ATOM),
                'external_status' => $root->external()?->event->payload()['input']['action'] ?? 'none_recorded',
                'can_request' => $root->permits('requested', $actor),
                'can_rescind' => $root->permits('rescinded', $actor),
                'legacy_review_required' => $legacy['review_required'],
                'legacy_status' => $legacy['status'], 'legacy_revision' => $legacy['revision'],
                'directory_sharing_restricted' => $person->directoryRestricted,
            ];
        });
    }

    public function decisionReceipt(EntityId $reference): array
    {
        $actor = $this->access->authenticatedUserId();
        return $this->transactions->run(function () use ($reference, $actor): array {
            [$person, $student] = $this->lockedOwner($actor);
            $budget = $this->budget();
            $core = $this->profiles->coreReference($person, $budget);
            $on = $this->clock->now();
            $legacy = $this->restrictions->directorySnapshot($person->id, $on, $budget);
            $root = $this->choices->load($person->id, $budget);
            $receipt = $root->receipt($reference);
            if (
                $receipt === null || !$receipt->event instanceof DirectoryPrivacyWasChosen ||
                $receipt->context->actor?->value !== $actor->value ||
                $receipt->event->payload()['student_id'] !== $student->value
            ) {
                throw new RecordNotFoundException(trans('Saved online privacy choice not found.'));
            }
            $this->choices->verifyOperation($reference);
            $this->audit->record($actor, 'student.directory_privacy_receipt_read', $student);
            $this->verify($actor, $person, $student, $core, $legacy, $root, $on, $budget);
            return DirectoryPrivacyLedger::receipt($receipt);
        });
    }

    public function choose(DirectoryPrivacyChoice $choice): array
    {
        return $this->choosing($choice, false);
    }

    /** The accepted choice's receipt, under the same owner checks; records nothing. */
    public function chosen(DirectoryPrivacyChoice $choice): array
    {
        return $this->choosing($choice, true);
    }

    private function choosing(DirectoryPrivacyChoice $choice, bool $replay): array
    {
        $actor = $this->access->authenticatedUserId();
        return $this->transactions->run(function () use ($actor, $choice, $replay): array {
            [$person, $student] = $this->lockedOwner($actor);
            if ($choice->person->value !== $person->id->value || $choice->student->value !== $student->value) {
                throw new AccessDeniedException();
            }
            $budget = $this->budget();
            $core = $this->profiles->coreReference($person, $budget);
            $on = $this->clock->now();
            $legacy = $this->restrictions->directorySnapshot($person->id, $on, $budget);
            $root = $this->choices->load($person->id, $budget);
            $receipt = $root->receipt($choice->operation);
            if ($receipt !== null) {
                if (
                    !$receipt->event instanceof DirectoryPrivacyWasChosen
                    || $receipt->context->actor?->value !== $actor->value
                    || !hash_equals($receipt->event->payload()['intent'], $choice->intent($actor))
                ) {
                    throw new ConcurrentModificationException(
                        trans('This choice reference belongs to another request.')
                    );
                }
                if (!$replay) {
                    $this->audit->record($actor, 'student.directory_privacy_receipt_read', $student);
                }
                $this->verify($actor, $person, $student, $core, $legacy, $root, $on, $budget);
                return DirectoryPrivacyLedger::receipt($receipt);
            }
            if ($replay) {
                throw new RecordNotFoundException(trans('Saved online privacy choice not found.'));
            }
            if (
                $choice->identityVersion !== $person->identityVersion || $choice->version !== $root->playhead()
                || !hash_equals($choice->legacyRevision, $legacy['revision'])
            ) {
                throw new ConcurrentModificationException(
                    trans('Privacy records changed. Refresh before choosing again.')
                );
            }
            if (!$root->permits($choice->action, $actor)) {
                throw new ValidationException([['field' => 'action', 'message' => trans(
                    'That privacy choice is unavailable. Refresh your current status.'
                )]]);
            }
            $this->choices->record($root, $choice, $actor, $on);
            $this->audit->record($actor, 'student.directory_privacy_' . $choice->action, $student);
            $accepted = $this->choices->load($person->id, $budget);
            $receipt = $accepted->receipt($choice->operation);
            if ($accepted->playhead() !== $root->playhead() + 1 || $receipt === null) {
                throw new ConcurrentModificationException(
                    trans('Privacy records changed before the choice completed.')
                );
            }
            $this->verify($actor, $person, $student, $core, $legacy, $accepted, $on, $budget);
            return DirectoryPrivacyLedger::receipt($receipt);
        });
    }

    /** @return array{Person,EntityId} */
    private function lockedOwner(EntityId $actor): array
    {
        [$person, $student] = $this->owner($actor);
        $this->students->lock($student);
        $this->people->lock($person->id);
        [$current, $currentStudent] = $this->owner($actor);
        if ($current->id->value !== $person->id->value || $currentStudent->value !== $student->value) {
            throw new AccessDeniedException();
        }
        return [$current, $currentStudent];
    }

    /** @return array{Person,EntityId} */
    private function owner(EntityId $actor): array
    {
        $person = $this->accounts->findByUser($actor);
        if ($person === null || $person->ownerUserId?->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        $current = $this->records->person($person->id);
        $student = $this->records->studentForPerson($person->id);
        if (
            $current->ownerUserId?->value !== $actor->value || $student === null
            || $this->records->student($student)->personId->value !== $current->id->value
            || $this->access->authenticatedUserId()->value !== $actor->value
        ) {
            throw new AccessDeniedException();
        }
        return [$current, $student];
    }

    private function verify(
        EntityId $actor,
        Person $person,
        EntityId $student,
        array $core,
        array $legacy,
        DirectoryPrivacy $root,
        DateTimeImmutable $on,
        HistoryReadBudget $budget,
    ): void {
        [$current, $currentStudent] = $this->owner($actor);
        if (
            $current->id->value !== $person->id->value || $currentStudent->value !== $student->value
            || ProfileFacts::of($person) !== ProfileFacts::of($current)
            || $this->profiles->coreReference($current, $budget) !== $core
            || $this->restrictions->directorySnapshot($person->id, $on, $budget) !== $legacy
            || DirectoryPrivacyLedger::reference($this->choices->load($person->id, $budget))
                !== DirectoryPrivacyLedger::reference($root)
            || $this->clock->now()->format('Y-m-d e') !== $on->format('Y-m-d e')
        ) {
            throw new ConcurrentModificationException(trans('Privacy records changed. Refresh before choosing again.'));
        }
        $budget->checkTime();
        if ($this->access->authenticatedUserId()->value !== $actor->value) {
            throw new AccessDeniedException();
        }
    }

    private function budget(): HistoryReadBudget
    {
        return new HistoryReadBudget(maximumBytes: 4 * 1024 * 1024, maximumMilliseconds: 5000);
    }
}
