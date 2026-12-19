<?php

declare(strict_types=1);

namespace Domain\Registration\Service;

use DateTimeImmutable;
use DateTimeZone;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Person\Person;
use Domain\Person\Repository\PersonAccountRepository;
use Domain\Registration\Repository\EnrollmentUpdatesRepository;
use Domain\Registration\Repository\RegistrationRepository;
use Domain\Registration\Waitlist\WaitlistLedger;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use Domain\Shared\ValueObject\DerivedIdentity;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

final readonly class EnrollmentUpdatesService
{
    public function __construct(
        private EnrollmentUpdatesRepository $updates,
        private PersonAccountRepository $accounts,
        private AdmissionsRepository $people,
        private RegistrationRepository $records,
        private EnrollmentLedger $ledger,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private WaitlistLedger $waitlists,
    ) {
    }

    private function person(EntityId $actor): Person
    {
        $person = $this->accounts->findByUser($actor);
        if (
            $person?->ownerUserId?->value !== $actor->value ||
            $this->access->authenticatedUserId()->value !== $actor->value
        ) {
            throw new AccessDeniedException();
        }
        return $person;
    }

    public function page(bool $unreadOnly = true, ?string $afterAt = null, ?EntityId $after = null): array
    {
        $actor = $this->access->authenticatedUserId();
        $person = $this->person($actor);
        $at = $afterAt === null ? null : DateTimeImmutable::createFromFormat(
            '!Y-m-d\TH:i:s.u\Z',
            $afterAt,
            new DateTimeZone('UTC'),
        );
        if (
            ($afterAt === null) !== ($after === null) ||
            ($afterAt !== null && (!$at || $at->format('Y-m-d\TH:i:s.u\Z') !== $afterAt))
        ) {
            throw new InvalidArgumentException(trans('Use the complete course-registration notification cursor.'));
        }
        $inventory = $this->updates->page($actor, $person->id, $unreadOnly, $afterAt, $after);
        $budget = new HistoryReadBudget(maximumBytes: 8388608, maximumMilliseconds: 5000);
        foreach ($inventory as $row) {
            if ($row['person_id'] !== $person->id->value) {
                throw new AccessDeniedException();
            }
            $this->source($row, $budget);
        }
        $budget->checkTime();
        if (
            $this->person($actor)->id->value !== $person->id->value ||
            $inventory !== $this->updates->page($actor, $person->id, $unreadOnly, $afterAt, $after)
        ) {
            throw new ConcurrentModificationException(trans(
                'Course-registration notifications changed. Refresh the list.',
            ));
        }
        $rows = array_slice($inventory, 0, 20);
        $items = array_map(static fn(array $row): array => array_intersect_key($row, array_flip([
            'id', 'status', 'recorded_at', 'course_code', 'course_title', 'section_code', 'term_code',
        ])) + ['revision' => (int) $row['revision'], 'unread' => $row['read_at'] === null], $rows);
        $last = $rows === [] ? null : $rows[array_key_last($rows)];
        return ['items' => $items,
            'next' => count($inventory) > 20 ? ['at' => $last['recorded_at'], 'id' => $last['id']] : null];
    }

    /** One owned notice with its verified enrollment decision and current student owner. */
    public function notice(EntityId $notice): array
    {
        $actor = $this->access->authenticatedUserId();
        $person = $this->person($actor);
        $row = $this->updates->owned($actor, $person->id, $notice) ?? throw new AccessDeniedException();
        if ($row['person_id'] !== $person->id->value) {
            throw new AccessDeniedException();
        }
        $student = new EntityId($row['student_id']);
        $this->requireOwner($actor, $person, $student);
        $budget = new HistoryReadBudget();
        $source = $this->source($row, $budget);
        if (
            $this->updates->owned($actor, $person->id, $notice) !== $row ||
            $this->source($row, $budget) !== $source
        ) {
            throw new ConcurrentModificationException(trans(
                'Course-registration notifications changed. Refresh the list.',
            ));
        }
        $this->requireOwner($actor, $person, $student);
        return [
            'unread' => $row['read_at'] === null,
            'notice_id' => $notice->value,
            'revision' => (int) $row['revision'],
            'status' => $row['status'],
            'student_id' => $student->value,
            'enrollment_id' => $row['enrollment_id'],
        ];
    }

    public function read(EntityId $notice, int $revision): void
    {
        $this->mutate($notice, $revision, false);
    }

    /** Deleting an absent notice succeeds, so a retry and a foreign reference look the same. */
    public function delete(EntityId $notice, int $revision): void
    {
        $this->mutate($notice, $revision, true);
    }

    /** Exact operational status, never a list or the restricted early-drop history. */
    public function ownerOutcome(EntityId $student, EntityId $enrollment): array
    {
        $actor = $this->access->authenticatedUserId();
        $person = $this->person($actor);
        try {
            $this->requireOwner($actor, $person, $student);
            $section = $this->ledger->notificationSection($enrollment, $student) ?? throw new AccessDeniedException();
            return $this->transactions->run(function () use ($actor, $person, $student, $enrollment, $section): array {
                $this->records->lockStudent($student);
                $this->people->lockPerson($person->id);
                $this->records->lockSection($section);
                $this->requireOwner($actor, $person, $student);
                if ($this->ledger->notificationSection($enrollment, $student)?->value !== $section->value) {
                    throw new AccessDeniedException();
                }
                $source = $this->ledger->ownerOutcomeFacts($enrollment, $student, new HistoryReadBudget());
                $facts = $source['facts'];
                $offering = $this->records->section($section);
                if ($facts['section_id'] !== $section->value || $facts['term_id'] !== $offering->termId->value) {
                    throw new CorruptHistoryException();
                }
                $course = $this->records->course(new EntityId($source['course_id']));
                $published = $source['course_code'] !== null;
                $canReviewNewRegistration = $source['status'] === 'dropped' && $source['provenance'] === 'registered' &&
                    $offering->courseId->value === $course->id->value && $offering->active && $course->active &&
                    $offering->webRegistration && $this->records->enrollment($student, $section) === null;
                $waitlist = $this->waitlistEntry($source['provenance'], $enrollment, $section, $student, $person->id);
                $this->requireOwner($actor, $person, $student);
                return [
                    'enrollment_id' => $enrollment->value,
                    'student_id' => $student->value,
                    'course_code' => $source['course_code'] ?? $course->code,
                    'course_title' => $source['course_title'] ?? $course->title,
                    'section_code' => $source['section_code'],
                    'label_source' => $source['provenance'] === 'observed_existing'
                        ? 'observed' : ($published ? 'accepted' : 'current_course'),
                    'term_code' => $source['term_code'],
                    'status' => $source['status'],
                    'effective_at' => str_replace(' ', 'T', $facts['status_at']) . 'Z',
                ] + ($canReviewNewRegistration ? ['new_registration_section_id' => $section->value] : [])
                    + ($waitlist === null ? [] : ['waitlist_entry_id' => $waitlist->value]);
            });
        } catch (RecordNotFoundException) {
            throw new AccessDeniedException();
        }
    }

    private function waitlistEntry(
        ?string $provenance,
        EntityId $enrollment,
        EntityId $section,
        EntityId $student,
        EntityId $person,
    ): ?EntityId {
        if ($provenance !== 'registered') {
            return null;
        }
        try {
            return $this->waitlists->completedEntryFor($enrollment, $section, $student, $person);
        } catch (CorruptHistoryException | ConcurrentModificationException | HistoryReadLimitException) {
            return null;
        }
    }

    private function requireOwner(EntityId $actor, Person $person, EntityId $student): void
    {
        if (
            $this->person($actor)->id->value !== $person->id->value ||
            $this->people->student($student)->personId->value !== $person->id->value
        ) {
            throw new AccessDeniedException();
        }
    }

    private function source(array $row, HistoryReadBudget $budget): array
    {
        $source = $this->ledger->notificationFacts(
            new EntityId($row['enrollment_id']),
            new EntityId($row['student_id']),
            $budget,
        );
        if (
            $source['decision_id'] !== $row['decision_id'] || $source['revision'] !== (int) $row['revision'] ||
            $source['status'] !== $row['status'] || $source['facts']['section_id'] !== $row['section_id'] ||
            DerivedIdentity::from(new EntityId($source['decision_id']), 'enrollment.notice')->value !== $row['id']
        ) {
            throw new CorruptHistoryException();
        }
        return $source;
    }

    private function mutate(EntityId $notice, int $revision, bool $delete): void
    {
        $actor = $this->access->authenticatedUserId();
        $person = $this->person($actor);
        if ($revision < 1) {
            throw new InvalidArgumentException(trans('Reload the current course-registration notification.'));
        }
        $this->transactions->run(function () use ($actor, $person, $notice, $revision, $delete): void {
            $initial = $this->updates->owned($actor, $person->id, $notice);
            if ($initial === null) {
                if ($delete) {
                    return;
                }
                throw new AccessDeniedException();
            }
            // Match the registration command's student/person/section lock order.
            $this->records->lockStudent(new EntityId($initial['student_id']));
            $this->people->lockPerson($person->id);
            $this->records->lockSection(new EntityId($initial['section_id']));
            $this->updates->lock($notice);
            $row = $this->updates->owned($actor, $person->id, $notice);
            if (
                $this->person($actor)->id->value !== $person->id->value || $row !== $initial ||
                (int) $row['revision'] !== $revision
            ) {
                throw new ConcurrentModificationException(trans(
                    'Reload the current course-registration notification.',
                ));
            }
            $budget = new HistoryReadBudget();
            $student = new EntityId($row['student_id']);
            if (!$delete) {
                $this->requireOwner($actor, $person, $student);
            }
            $source = $delete ? null : $this->source($row, $budget);
            if ($delete) {
                $this->updates->delete($actor, $person->id, $notice);
                $this->audit->record($actor, 'enrollment.notification_deleted', $notice);
            } elseif ($row['read_at'] === null) {
                $row['read_at'] = $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
                $this->updates->markRead($actor, $notice, $row['read_at']);
                $this->audit->record($actor, 'enrollment.notification_read', $notice);
            }
            if (
                $this->person($actor)->id->value !== $person->id->value ||
                $this->updates->owned($actor, $person->id, $notice) !== ($delete ? null : $row) ||
                (!$delete && $this->source($row, $budget) !== $source)
            ) {
                throw new ConcurrentModificationException(trans(
                    'Course-registration notifications changed. Refresh the list.',
                ));
            }
            if (!$delete) {
                $this->requireOwner($actor, $person, $student);
            }
        });
    }
}
