<?php

declare(strict_types=1);

namespace Domain\Import\Repository;

use Domain\Shared\ValueObject\EntityId;

/** Current state of imported student records; their history is the imported-student-record event stream. */
interface StudentImportRepository
{
    /** Programs by upper-case code. @param list<string> $codes
     * @return array<string,list<array{id:string,code:string,title:string}>> */
    public function programs(array $codes): array;

    /** Terms by upper-case code. @param list<string> $codes
     * @return array<string,array{id:string,code:string}> */
    public function terms(array $codes): array;

    /** People whose sign-in account uses one of these emails, keyed by lower-case email.
     * @param list<string> $emails
     * @return array<string,array{person_id:string,given_name:string,family_name:string,institutional_id:string,
     *     student_id:?string}> */
    public function peopleByEmail(#[\SensitiveParameter] array $emails): array;

    /** @return array{person_id:string,given_name:string,family_name:string,institutional_id:string,email:?string,
     *     student_id:?string}|null */
    public function person(EntityId $person): ?array;

    /** Earlier records from this source, keyed by lower-case external ID. @param list<string> $externalIds
     * @return array<string,list<array<string,mixed>>> */
    public function bySource(string $source, array $externalIds): array;

    /** Open (unverified or verified) records that name one of these people. @param list<string> $people
     * @return array<string,list<array<string,mixed>>> */
    public function openForPeople(array $people): array;

    /** @return array<string,mixed>|null */
    public function record(EntityId $id): ?array;

    /** Locks and returns the record. @return array<string,mixed>|null */
    public function lock(EntityId $id): ?array;

    /** @param array<string,mixed> $row */
    public function insert(array $row): void;

    /** Expected-version update of the current state. @param array<string,mixed> $changes */
    public function update(EntityId $id, int $version, array $changes): void;

    /** @return list<array<string,mixed>> */
    public function page(string $state, ?EntityId $job, ?EntityId $after, int $limit): array;

    /** Unverified records of one import job, in id order. @return list<string> */
    public function unverifiedInJob(EntityId $job, int $limit): array;

    /** Creates the student and its first program, the same current-state rows matriculation creates. */
    public function createStudent(
        EntityId $student,
        EntityId $assignment,
        EntityId $person,
        EntityId $program,
        EntityId $term,
        bool $active,
        string $programStatus,
    ): void;

    public function studentForPerson(EntityId $person): ?string;
}
