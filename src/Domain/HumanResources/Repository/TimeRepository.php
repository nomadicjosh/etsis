<?php

declare(strict_types=1);

namespace Domain\HumanResources\Repository;

use Domain\HumanResources\Employee;
use Domain\HumanResources\TimeEntry;
use Domain\HumanResources\ValueObject\TimeSubmission;
use Domain\Scheduling\TimeSlot;
use Domain\Shared\ValueObject\EntityId;

interface TimeRepository
{
    public function addEmployee(EntityId $id, EntityId $person, string $jobTitle): void;
    public function employee(EntityId $id): Employee;
    public function employeeForPerson(EntityId $person): ?Employee;
    public function saveEmployee(Employee $employee): void;
    /** @return list<array<string, mixed>> */
    public function entries(EntityId $employee, ?EntityId $after, int $limit): array;
    /** @return list<TimeEntry> Entries overlapping the window, ordered by work time and stable ID. */
    public function inWindow(EntityId $employee, TimeSlot $window, int $limit): array;
    /** Resolve the person only when employment is active, for new time submissions. */
    public function employeePerson(EntityId $employee): EntityId;
    public function lockEmployee(EntityId $employee): void;
    public function submission(EntityId $operation): ?TimeSubmission;
    public function add(TimeEntry $entry, TimeSubmission $submission): void;
    public function get(EntityId $id): TimeEntry;
    public function save(TimeEntry $entry, int $expectedVersion): void;
}
