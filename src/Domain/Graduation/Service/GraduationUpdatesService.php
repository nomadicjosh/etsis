<?php

declare(strict_types=1);

namespace Domain\Graduation\Service;

use DateTimeImmutable;
use DateTimeZone;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Person\Person;
use Domain\Person\Repository\PersonAccountRepository;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\DerivedIdentity;
use Domain\Shared\ValueObject\EntityId;
use Domain\Graduation\Repository\GraduationUpdatesRepository;
use Domain\Student\Repository\StudentRecordRepository;
use Domain\Student\StudentProgram;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans_html;

/** Account-pinned disposable notices; only the existing owner presentation exposes graduation facts. */
final readonly class GraduationUpdatesService
{
    public function __construct(
        private GraduationUpdatesRepository $updates,
        private StudentRecordRepository $students,
        private AdmissionsRepository $people,
        private PersonAccountRepository $accounts,
        private GraduationService $graduation,
        private GraduationReader $reader,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {
    }

    private function person(EntityId $actor): Person
    {
        $person = $this->accounts->findByUser($actor);
        if (
            $person?->ownerUserId?->value !== $actor->value
            || $this->access->authenticatedUserId()->value !== $actor->value
        ) {
            throw new AccessDeniedException();
        }
        return $person;
    }

    public function page(bool $unreadOnly = true, ?string $afterAt = null, ?EntityId $after = null): array
    {
        $actor = $this->access->authenticatedUserId();
        $person = $this->person($actor);
        if (($afterAt === null) !== ($after === null)) {
            throw new InvalidArgumentException(trans_html('Use the complete graduation notification cursor.'));
        }
        if ($afterAt !== null) {
            $at = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s.u\Z', $afterAt);
            if (!$at || $at->format('Y-m-d\TH:i:s.u\Z') !== $afterAt) {
                throw new InvalidArgumentException(trans_html('Use a valid graduation notification cursor.'));
            }
        }
        $inventory = $this->updates->page($actor, $person->id, $unreadOnly, $afterAt, $after);
        $budget = new HistoryReadBudget();
        foreach ($inventory as $entry) {
            $notice = new EntityId($entry['id']);
            $row = $this->updates->owned($actor, $person->id, $notice);
            if (
                $row === null
                || $row['owner_user_id'] !== $actor->value
                || $row['person_id'] !== $person->id->value
                || $entry['id'] !== $row['id']
                || (int) $entry['revision'] !== (int) $row['revision']
                || $entry['status'] !== $row['status']
                || $entry['recorded_at'] !== $row['recorded_at']
                || $entry['read_at'] !== $row['read_at']
                || ($unreadOnly && $row['read_at'] !== null)
            ) {
                throw new ConcurrentModificationException(trans_html('Reload the current graduation notification.'));
            }
            $student = new EntityId($row['student_id']);
            $pursuit = new EntityId($row['pursuit_id']);
            $root = $this->reader->load($student, $pursuit, $budget);
            $this->verifyReference($row, $root->state(), $root->receipt($row['operation_id']));
        }
        $rows = array_slice($inventory, 0, 20);
        $items = array_map(static fn (array $row): array => array_intersect_key(
            $row,
            array_flip(['id', 'status', 'recorded_at', 'program_code', 'program_title'])
        )
            + ['revision' => (int) $row['revision'], 'unread' => $row['read_at'] === null], $rows);
        if (
            $this->person($actor)->id->value !== $person->id->value
            || $inventory !== $this->updates->page($actor, $person->id, $unreadOnly, $afterAt, $after)
        ) {
            throw new ConcurrentModificationException(trans_html('Graduation notifications changed. Reopen the list.'));
        }
        $last = $rows === [] ? null : $rows[array_key_last($rows)];
        return ['items' => $items,
            'next' => count($inventory) > 20 ? ['at' => $last['recorded_at'], 'id' => $last['id']] : null];
    }

    private function verifyReference(array $row, array $state, ?array $receipt): void
    {
        if (
            $state['version'] !== (int) $row['revision']
            || $state['student_id'] !== $row['student_id']
            || $state['person_id'] !== $row['person_id']
            || $state['decision_id'] !== $row['operation_id']
            || ($receipt['action'] ?? null) !== $row['status']
            || DerivedIdentity::from(new EntityId($row['operation_id']), 'graduation.outcome-notification')->value
                !== $row['id']
        ) {
            throw new ConcurrentModificationException(trans_html('Reload the current graduation notification.'));
        }
    }

    /** Commands and notice mutations share student → person → notice ordering. */
    private function lock(EntityId $actor, Person $person, EntityId $notice, array $row): StudentProgram
    {
        $this->students->lock(new EntityId($row['student_id']));
        $this->people->lockPerson($person->id);
        $this->updates->lock($notice);
        $pursuit = $this->students->assignment(new EntityId($row['pursuit_id']));
        if (
            $this->person($actor)->id->value !== $person->id->value
            || $this->updates->owned($actor, $person->id, $notice) !== $row
        ) {
            throw new ConcurrentModificationException(trans_html('Graduation notifications changed. Reopen the list.'));
        }
        return $pursuit;
    }

    private function verify(
        EntityId $actor,
        Person $person,
        EntityId $notice,
        ?array $row,
        StudentProgram $pursuit,
    ): void {
        if (
            $this->person($actor)->id->value !== $person->id->value
            || $this->people->student($pursuit->studentId)->personId->value !== $person->id->value
            || $this->students->assignment($pursuit->id) != $pursuit
            || $this->updates->owned($actor, $person->id, $notice) != $row
        ) {
            throw new ConcurrentModificationException(
                trans_html('The graduation notification changed before completion.')
            );
        }
    }

    public function detail(EntityId $notice): array
    {
        $actor = $this->access->authenticatedUserId();
        $person = $this->person($actor);
        return $this->transactions->run(function () use ($actor, $person, $notice): array {
            $row = $this->updates->owned($actor, $person->id, $notice) ?? throw new AccessDeniedException();
            $pursuit = $this->lock($actor, $person, $notice, $row);
            $budget = new HistoryReadBudget();
            $graduation = $this->graduation->current($pursuit->studentId, $pursuit->id, 'owner', $budget);
            $root = $this->reader->load($pursuit->studentId, $pursuit->id, $budget);
            $state = $root->state();
            $this->verifyReference($row, $state, $root->receipt($row['operation_id']));
            if ($graduation['version'] !== (int) $row['revision']) {
                throw new ConcurrentModificationException(trans_html('Reload the current graduation notification.'));
            }
            $this->audit->record($actor, 'graduation.notification_viewed', $notice);
            $program = $this->students->program($pursuit->programId);
            $this->verify($actor, $person, $notice, $row, $pursuit);
            if ($this->reader->load($pursuit->studentId, $pursuit->id, $budget)->state() !== $state) {
                throw new ConcurrentModificationException(trans_html('Reload the current graduation notification.'));
            }
            return ['notice_id' => $row['id'], 'student_id' => $pursuit->studentId->value,
                'pursuit_id' => $pursuit->id->value, 'program_code' => $program['code'],
                'program_title' => $program['title'],
                'recorded_at' => $row['recorded_at'], 'status' => $row['status']]
                + ($row['status'] === 'eligibility' ? [] : [
                    'evaluation_version' => $root->credentialEvaluationVersion($row['operation_id']),
                ]) + array_intersect_key(
                    $graduation,
                    array_flip(['version', 'credential', 'eligibility', 'ever_awarded']),
                );
        });
    }

    public function read(EntityId $notice, int $revision): array
    {
        return $this->mutate($notice, $revision, false);
    }

    public function delete(EntityId $notice, int $revision): array
    {
        return $this->mutate($notice, $revision, true);
    }

    private function mutate(EntityId $notice, int $revision, bool $delete): array
    {
        $actor = $this->access->authenticatedUserId();
        $person = $this->person($actor);
        return $this->transactions->run(function () use ($actor, $person, $notice, $revision, $delete): array {
            $row = $this->updates->owned($actor, $person->id, $notice);
            if ($row === null && $delete) {
                return ['deleted' => true];
            }
            if ($row === null) {
                throw new AccessDeniedException();
            }
            $pursuit = $this->lock($actor, $person, $notice, $row);
            if ((int) $row['revision'] !== $revision) {
                throw new ConcurrentModificationException(trans_html('Reload the current graduation notification.'));
            }
            if ($delete) {
                $this->updates->delete($actor, $person->id, $notice);
                $this->audit->record($actor, 'graduation.notification_deleted', $notice);
            } elseif ($row['read_at'] === null) {
                $row['read_at'] = $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
                $this->updates->markRead($actor, $notice, $row['read_at']);
                $this->audit->record($actor, 'graduation.notification_read', $notice);
            }
            $this->verify($actor, $person, $notice, $delete ? null : $row, $pursuit);
            return $delete ? ['deleted' => true] : ['unread' => false];
        });
    }
}
