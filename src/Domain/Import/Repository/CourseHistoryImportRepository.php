<?php

declare(strict_types=1);

namespace Domain\Import\Repository;

use Domain\Shared\ValueObject\EntityId;

/** Lookups and current-state rows for past course grade and transfer credit imports. */
interface CourseHistoryImportRepository
{
    /** @param list<string> $codes upper-case @return array<string,array{id:string,code:string,ends_on:string}> */
    public function terms(array $codes): array;

    /** @param list<string> $codes upper-case @return array<string,list<array{id:string,code:string,title:string}>> */
    public function courses(array $codes): array;

    /** @param list<string> $codes upper-case @return array<string,list<array<string,string>>> */
    public function institutions(array $codes): array;

    /**
     * Students a phase-1 import of the same source created, by lower-case source ID.
     * @param list<string> $keys
     * @return array<string,list<array<string,mixed>>>
     */
    public function importedStudents(string $source, array $keys): array;

    /**
     * Existing students by institutional ID, with their program assignments.
     * @param list<string> $ids
     * @return array<string,array{student_id:string,assignments:list<array{id:string,code:string}>}>
     */
    public function studentsByInstitutionalId(#[\SensitiveParameter] array $ids): array;

    /** @param list<string> $keys lower-case @return array<string,list<array<string,mixed>>> */
    public function bySource(string $kind, string $source, array $keys): array;

    /**
     * Existing institutional coursework and open imports for these students, keyed student|course|term.
     * @param list<string> $students
     * @return array<string,int>
     */
    public function attempts(array $students): array;

    public function record(EntityId $id): ?array;

    public function lock(EntityId $id): ?array;

    /** @param array<string,mixed> $row */
    public function insert(array $row): void;

    /** @param array<string,mixed> $changes */
    public function update(EntityId $id, int $version, array $changes): void;

    /** @return list<array<string,mixed>> */
    public function page(string $state, ?EntityId $job, ?EntityId $student, ?EntityId $after, int $limit): array;

    /** Unverified records of one student, in id order. @return list<array<string,mixed>> */
    public function unverifiedForStudent(EntityId $student, ?EntityId $job, int $limit): array;

    /** Distinct students with unverified records in a job. @return list<string> */
    public function unverifiedStudentsInJob(EntityId $job, int $limit): array;

    public function lockStudent(EntityId $student): void;

    /** @return array{id:string,code:string,title:string} */
    public function course(EntityId $course): array;

    /** @return array{id:string,code:string,ends_on:string} */
    public function term(EntityId $term): array;

    public function assignmentBelongs(EntityId $assignment, EntityId $student): bool;

    /** Institutional GPA credits and quality points now recorded, for an estimate. @return array<string,int> */
    public function institutionalGpaTotals(EntityId $student): array;

    public function markStandingRecheck(EntityId $student): void;
}
