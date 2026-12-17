<?php

declare(strict_types=1);

namespace Domain\Finance\Service;

use DateTimeZone;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\Repository\TaxFormRequestRepository;
use Domain\Finance\TaxFormRequest;
use Domain\Person\Person;
use Domain\Person\Repository\PersonAccountRepository;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;

final readonly class TaxFormRequestService
{
    public function __construct(
        private TaxFormRequestRepository $requests,
        private AdmissionsRepository $students,
        private PersonAccountRepository $people,
        private StudentAccess $access,
        private AuditTrail $audit,
        private UnitOfWork $transactions,
        private Clock $clock,
    ) {
    }

    private function actor(bool $staff, ?EntityId $expected = null): EntityId
    {
        $actor = $this->access->authenticatedUserId();
        if ($expected !== null && $actor->value !== $expected->value) {
            throw new AccessDeniedException();
        }
        if ($staff) {
            foreach (['sis:student:read', 'sis:finance:read', 'sis:finance:tax-forms'] as $permission) {
                if ($this->access->requirePermission($permission)->value !== $actor->value) {
                    throw new AccessDeniedException();
                }
            }
        }
        return $actor;
    }

    private function person(EntityId $student, EntityId $actor, bool $staff): Person
    {
        $person = $this->students->person($this->students->student($student)->personId);
        if (
            $person->ownerUserId === null ||
            ($actor->value === $person->ownerUserId->value) === $staff ||
            $this->people->findByUser($person->ownerUserId)?->id->value !== $person->id->value
        ) {
            throw new AccessDeniedException();
        }
        return $person;
    }

    private function now(): string
    {
        return $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }

    /** Only the authorized office reads across students. */
    public function page(?EntityId $student, ?EntityId $after = null): array
    {
        $staff = $student === null;
        $actor = $this->actor($staff);
        return $this->transactions->run(function () use ($student, $actor, $after, $staff): array {
            $owner = $student === null ? null : $this->person($student, $actor, false);
            $rows = $this->requests->page($actor, $student, $after);
            $items = [];
            foreach (array_slice($rows, 0, 10) as $request) {
                $person = $this->person($request->student, $actor, $staff);
                $this->verify($request, $student ?? $request->student, $person);
                if ($staff && $request->status !== 'open') {
                    throw new AccessDeniedException();
                }
                $this->audit->record($actor, 'tax_form.request_read', $request->id);
                $items[] = $request->view();
            }
            if (
                $student !== null &&
                $this->person($student, $actor, false)->id->value !== $owner?->id->value
            ) {
                throw new AccessDeniedException();
            }
            foreach ($rows as $request) {
                $this->verify(
                    $request,
                    $student ?? $request->student,
                    $this->person($request->student, $actor, $staff)
                );
                if ($staff && $request->status !== 'open') {
                    throw new AccessDeniedException();
                }
            }
            $this->actor($staff, $actor);
            $facts = static fn(TaxFormRequest $request): array => $request->facts();
            if (array_map($facts, $this->requests->page($actor, $student, $after)) !== array_map($facts, $rows)) {
                throw new ConcurrentModificationException(
                    'The request page changed. Check the current requests again.'
                );
            }
            return [
                'student_id' => $student?->value,
                'after' => $after?->value,
                'items' => $items,
                'next_after' => count($rows) > 10 ? $items[9]['id'] : null,
                'current_year' => (int) substr($this->now(), 0, 4),
                'new_id' => $staff ? null : EntityId::generate()->value,
            ];
        });
    }

    /** Owners can check their own request. Staff can check only outcomes they recorded. */
    public function receipt(EntityId $id, ?EntityId $student): ?array
    {
        $staff = $student === null;
        $actor = $this->actor($staff);
        return $this->transactions->run(function () use ($id, $student, $staff, $actor): ?array {
            if ($student !== null) {
                $this->person($student, $actor, false);
            }
            $record = $this->requests->find($id);
            if (
                $record === null ||
                ($staff && $record->resolvedBy?->value !== $actor->value) ||
                (!$staff && ($record->owner->value !== $actor->value || $record->student->value !== $student->value))
            ) {
                return null;
            }
            $this->verify($record, $record->student, $this->person($record->student, $actor, $staff));
            $this->audit->record($actor, 'tax_form.receipt_read', $id);
            $this->verifyCurrent($record);
            $this->verify($record, $record->student, $this->person($record->student, $actor, $staff));
            $this->actor($staff, $actor);
            return $record->view();
        });
    }

    public function review(EntityId $id): array
    {
        $actor = $this->actor(true);
        return $this->transactions->run(function () use ($id, $actor): array {
            $request = $this->requests->find($id);
            if ($request === null || $request->status !== 'open') {
                throw new RecordNotFoundException();
            }
            $student = $request->student;
            $this->verify($request, $student, $this->person($student, $actor, true));
            $this->audit->record($actor, 'tax_form.request_review', $id);
            $person = $this->person($student, $actor, true);
            $this->verify($request, $student, $person);
            $this->actor(true, $actor);
            $this->verifyCurrent($request);
            return $request->view() + [
                'person_id' => $person->id->value,
                'institutional_id' => $person->institutionalId->value,
            ];
        });
    }

    private function verifyCurrent(TaxFormRequest $request): void
    {
        if ($this->requests->find($request->id)?->facts() !== $request->facts()) {
            throw new ConcurrentModificationException('Check the current request again.');
        }
    }

    private function verify(TaxFormRequest $request, EntityId $student, Person $person): void
    {
        if (
            $request->student->value !== $student->value || $request->person->value !== $person->id->value ||
            $request->owner->value !== $person->ownerUserId?->value
        ) {
            throw new RecordNotFoundException();
        }
    }

    public function change(
        EntityId $student,
        EntityId $id,
        int $year,
        string $kind,
        string $action,
        bool $staff,
    ): array {
        if (!in_array($action, $staff ? ['mailed', 'reviewed', 'contact'] : ['open', 'cancelled'], true)) {
            throw new AccessDeniedException();
        }
        $actor = $this->actor($staff);
        $route = $this->person($student, $actor, $staff);
        return $this->transactions->run(function () use (
            $student,
            $id,
            $year,
            $kind,
            $action,
            $staff,
            $actor,
            $route,
        ): array {
            $this->students->lockPerson($route->id);
            $person = $this->person($student, $actor, $staff);
            if ($person->id->value !== $route->id->value) {
                throw new AccessDeniedException();
            }
            $request = $this->requests->find($id);
            $changed = $request === null;
            if ($request === null) {
                if ($action !== 'open') {
                    throw new RecordNotFoundException();
                }
                $request = new TaxFormRequest($id, $student, $person->id, $actor, $year, $kind, $this->now());
                $pending = $this->requests->pending($student, $actor);
                foreach ($pending as $item) {
                    $this->verify($item, $student, $person);
                    if ($item->year === $year && $item->kind === $kind) {
                        throw new ConcurrentModificationException('An open request already exists.');
                    }
                }
                if (count($pending) >= 100) {
                    throw new ConcurrentModificationException('Review existing requests first.');
                }
                $this->requests->add($request);
            } else {
                $this->verify($request, $student, $person);
                if ($year !== $request->year || $kind !== $request->kind) {
                    throw new ConcurrentModificationException('The request does not match.');
                }
                if ($action !== 'open') {
                    $result = $request->finish($actor, $action, $this->now());
                    if ($result !== $request) {
                        $changed = true;
                        $this->requests->finish($result);
                        $request = $result;
                    }
                }
            }
            $this->audit->record($actor, 'tax_form.request_' . ($changed ? $action : 'retry'), $id);
            $this->actor($staff, $actor);
            $this->verify($request, $student, $this->person($student, $actor, $staff));
            $this->verifyCurrent($request);
            return $request->view();
        });
    }
}
