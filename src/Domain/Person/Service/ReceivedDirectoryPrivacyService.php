<?php

declare(strict_types=1);

namespace Domain\Person\Service;

use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Person\Event\DirectoryPrivacyRequestWasRecorded;
use Domain\Person\Repository\PersonProfileRepository;
use Domain\Person\ValueObject\ProfileFacts;
use Domain\Person\ValueObject\ReceivedDirectoryPrivacyRequest;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\Service\ReviewProof;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Repository\StudentRecordRepository;
use Domain\Student\Service\RestrictionLedger;

use function Codefy\Framework\Helpers\trans;

/** Private institutional receipts, separate from the owner's online election and existing holds. */
final readonly class ReceivedDirectoryPrivacyService
{
    public function __construct(
        private AdmissionsRepository $records,
        private StudentRecordRepository $students,
        private PersonProfileRepository $people,
        private PersonProfileAccess $profilesAccess,
        private ProfileLedger $profiles,
        private RestrictionLedger $restrictions,
        private DirectoryPrivacyLedger $choices,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private ReviewProof $proof,
    ) {
    }

    public function context(EntityId $student): array
    {
        return $this->run($student, function (EntityId $actor, array $state, HistoryReadBudget $budget): array {
            $this->audit->record($actor, 'student.directory_received_read', $state['student']);
            $this->verify($actor, $state, $budget);
            $external = $state['root']->external();
            $input = $external?->event->payload()['input'];
            $sourceRevisions = $state['legacy']['directory_hold_revisions'];
            $reviewed = [];
            $reviewedOperations = [];
            foreach ($state['root']->reviewedLegacyHolds() as $id => $review) {
                if ($review['revision'] !== null && ($sourceRevisions[$id] ?? null) === $review['revision']) {
                    $reviewed[$id] = $review['received_on'];
                    $reviewedOperations[$id] = $review['operation'];
                }
            }
            return [
                'person_id' => $state['person']->id->value, 'student_id' => $state['student']->value,
                'name' => $state['person']->givenName . ' ' . $state['person']->familyName,
                'institutional_id' => $state['person']->institutionalId->value,
                'identity_version' => $state['person']->identityVersion, 'version' => $state['root']->playhead(),
                'revision' => $state['revision'], 'operation_id' => EntityId::generate()->value,
                'today' => $state['on']->format('Y-m-d'),
                'online_status' => $state['root']->online()?->event->payload()['action'] ?? 'none_recorded',
                'legacy_review_required' => $state['legacy']['review_required'],
                'legacy_status' => $state['legacy']['status'],
                'legacy_restriction_ids' => $state['legacy']['directory_hold_ids'],
                'legacy_restriction_revisions' => $sourceRevisions,
                'legacy_restriction_dates' => $state['legacy']['directory_hold_dates'],
                'reviewed_legacy_holds' => $reviewed,
                'reviewed_legacy_operations' => $reviewedOperations,
                'pending_legacy_holds' => array_values(array_diff(
                    $state['legacy']['pending_directory_holds'],
                    array_keys($reviewed)
                )),
                'external' => $input === null ? null : array_intersect_key($input, array_flip([
                    'operation_id', 'action', 'received_on', 'method',
                    'evidence_reference', 'policy_reference', 'reason', 'legacy_restriction_id',
                ])) + ['recorded_at' => $external->context->effectiveAt?->format(DATE_ATOM)],
            ];
        });
    }

    public function decisionReceipt(EntityId $student, EntityId $reference): array
    {
        return $this->run($student, function (
            EntityId $actor,
            array $state,
            HistoryReadBudget $budget,
        ) use (
            $student,
            $reference,
        ): array {
            $receipt = $state['root']->receipt($reference);
            if (
                $receipt === null || !$receipt->event instanceof DirectoryPrivacyRequestWasRecorded ||
                $receipt->context->actor?->value !== $actor->value ||
                $receipt->event->payload()['input']['student_id'] !== $student->value
            ) {
                throw new RecordNotFoundException(trans('Saved received privacy decision not found.'));
            }
            $this->audit->record($actor, 'student.directory_received_receipt_read', $student);
            $this->verify($actor, $state, $budget);
            $this->choices->verifyOperation($reference);
            $input = $receipt->event->payload()['input'];
            return DirectoryPrivacyLedger::receivedReceipt($receipt) + [
                'received_on' => $input['received_on'],
                'method' => $input['method'],
            ];
        });
    }

    public function review(EntityId $student, ReceivedDirectoryPrivacyRequest $command): array
    {
        return $this->run($student, function (
            EntityId $actor,
            array $state,
            HistoryReadBudget $budget,
        ) use ($command): array {
            $this->fresh($command, $state);
            $intent = $command->intent($actor, $state['person']->ownerUserId);
            $this->audit->record($actor, 'student.directory_received_reviewed', $state['student']);
            $this->verify($actor, $state, $budget);
            return ['command' => $command->fields(), 'review_token' => $this->proof->issue(
                'directory_privacy',
                'received_request',
                $state['student'],
                $actor,
                $command->operation,
                $intent
            )];
        });
    }

    public function confirm(
        EntityId $student,
        ReceivedDirectoryPrivacyRequest $command,
        #[\SensitiveParameter] string $token,
    ): array {
        return $this->confirming($student, $command, $token, false);
    }

    /** The recorded request's receipt, under the same permission and proof checks; records nothing. */
    public function confirmed(
        EntityId $student,
        ReceivedDirectoryPrivacyRequest $command,
        #[\SensitiveParameter] string $token,
    ): array {
        return $this->confirming($student, $command, $token, true);
    }

    private function confirming(
        EntityId $student,
        ReceivedDirectoryPrivacyRequest $command,
        #[\SensitiveParameter] string $token,
        bool $replay,
    ): array {
        return $this->run($student, function (
            EntityId $actor,
            array $state,
            HistoryReadBudget $budget,
        ) use (
            $command,
            $token,
            $student,
            $replay,
        ): array {
            if (
                $command->person->value !== $state['person']->id->value
                || $command->student->value !== $state['student']->value
            ) {
                throw new AccessDeniedException();
            }
            $receipt = $state['root']->receipt($command->operation);
            if ($receipt !== null) {
                $data = $receipt->event->payload();
                if (
                    !$receipt->event instanceof DirectoryPrivacyRequestWasRecorded
                    || $receipt->context->actor?->value !== $actor->value
                    || !hash_equals($data['intent'], $command->intent($actor, new EntityId($data['owner_user_id'])))
                ) {
                    throw new ConcurrentModificationException(trans('This receipt belongs to another request.'));
                }
                $this->proof->validate(
                    $token,
                    'directory_privacy',
                    'received_request',
                    $student,
                    $actor,
                    $command->operation,
                    $data['intent'],
                    accepted: true
                );
                if (!$replay) {
                    $this->audit->record($actor, 'student.directory_received_receipt_read', $student);
                }
                $this->verify($actor, $state, $budget);
                $this->choices->verifyOperation($command->operation);
                return DirectoryPrivacyLedger::receivedReceipt($receipt);
            }
            if ($replay) {
                throw new RecordNotFoundException(trans('Recorded privacy request not found.'));
            }
            $intent = $command->intent($actor, $state['person']->ownerUserId);
            $this->proof->validate(
                $token,
                'directory_privacy',
                'received_request',
                $student,
                $actor,
                $command->operation,
                $intent
            );
            $this->fresh($command, $state);
            $this->choices->recordReceived(
                $state['root'],
                $command,
                $actor,
                $state['person']->ownerUserId,
                $state['on']
            );
            $this->audit->record($actor, 'student.directory_received_' . $command->action, $student);
            $accepted = $this->choices->load($command->person, $budget);
            $receipt = $accepted->receipt($command->operation);
            if ($accepted->playhead() !== $state['root']->playhead() + 1 || $receipt === null) {
                throw new ConcurrentModificationException(trans('Privacy records changed before recording completed.'));
            }
            $state['root'] = $accepted;
            $this->verify($actor, $state, $budget);
            $this->choices->verifyOperation($command->operation);
            return DirectoryPrivacyLedger::receivedReceipt($receipt);
        });
    }

    private function fresh(ReceivedDirectoryPrivacyRequest $command, array $state): void
    {
        if (
            $command->person->value !== $state['person']->id->value
            || $command->student->value !== $state['student']->value
        ) {
            throw new AccessDeniedException();
        }
        if (
            $command->identityVersion !== $state['person']->identityVersion
            || $command->version !== $state['root']->playhead() || $command->revision !== $state['revision']
        ) {
            throw new ConcurrentModificationException(trans('Privacy records changed. Refresh and review again.'));
        }
        if (
            $command->legacyRestriction !== null
            && !in_array($command->legacyRestriction->value, $state['legacy']['directory_hold_ids'], true)
        ) {
            throw new ValidationException([['field' => 'legacy_restriction_id', 'message' => trans(
                'Choose a legacy directory restriction from this student’s current review.'
            )]]);
        }
        if (
            in_array($command->action, ['hold_verified', 'hold_voided'], true) && (
                $command->legacyRestrictionRevision === null
                || $command->legacyRestrictionRevision
                    !== ($state['legacy']['directory_hold_revisions'][$command->legacyRestriction->value] ?? null)
            )
        ) {
            throw new ConcurrentModificationException(trans('The legacy restriction changed. Review its evidence again.'));
        }
        if (
            !$state['root']->permitsReceived($command)
            || ($command->receivedOn !== null && $command->receivedOn > $state['on']->format('Y-m-d'))
        ) {
            throw new ValidationException([['field' => 'action', 'message' => trans(
                'Select an available action and the actual receipt or hold decision date. Review the current record.'
            )]]);
        }
    }

    private function run(EntityId $student, callable $work): array
    {
        $actor = $this->access->requirePermission('sis:student:read');
        return $this->transactions->run(function () use ($student, $actor, $work): array {
            $this->profilesAccess->lockStaffRoles();
            $this->students->lock($student);
            $record = $this->records->student($student);
            $this->people->lock($record->personId);
            $person = $this->profilesAccess->person($actor, $record->personId, true);
            $budget = new HistoryReadBudget(maximumBytes: 4 * 1024 * 1024, maximumMilliseconds: 5000);
            $core = $this->profiles->coreReference($person, $budget);
            $on = $this->clock->now();
            $legacy = $this->restrictions->directorySnapshot($person->id, $on, $budget);
            $root = $this->choices->load($person->id, $budget);
            $revision = hash('sha256', json_encode([ProfileFacts::of($person), $student->value, $core,
                $legacy, DirectoryPrivacyLedger::reference($root), $on->format('Y-m-d e')], JSON_THROW_ON_ERROR));
            return $work($actor, [
                'person' => $person, 'student' => $student, 'core' => $core, 'on' => $on,
                'legacy' => $legacy, 'root' => $root, 'revision' => $revision,
            ], $budget);
        });
    }

    private function verify(EntityId $actor, array $state, HistoryReadBudget $budget): void
    {
        $person = $state['person'];
        $current = $this->profilesAccess->person($actor, $person->id, true);
        if (
            $this->records->student($state['student'])->personId->value !== $person->id->value
            || ProfileFacts::of($current) !== ProfileFacts::of($person)
            || $this->profiles->coreReference($current, $budget) !== $state['core']
            || $this->restrictions->directorySnapshot($person->id, $state['on'], $budget) !== $state['legacy']
            || DirectoryPrivacyLedger::reference($this->choices->load($person->id, $budget))
                !== DirectoryPrivacyLedger::reference($state['root'])
            || $this->clock->now()->format('Y-m-d e') !== $state['on']->format('Y-m-d e')
        ) {
            throw new ConcurrentModificationException(trans('Privacy records changed. Refresh and review again.'));
        }
        $budget->checkTime();
        $this->profilesAccess->person($actor, $person->id, true);
        if (
            $this->access->requirePermission('sis:student:read')->value !== $actor->value
            || $this->access->authenticatedUserId()->value !== $actor->value
        ) {
            throw new AccessDeniedException();
        }
    }
}
