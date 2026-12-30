<?php

declare(strict_types=1);

namespace Domain\Import\Repository;

use Domain\Shared\ValueObject\EntityId;

/** Lookups and current-state rows for opening balance imports. */
interface OpeningBalanceImportRepository
{
    /** @param list<string> $codes upper-case @return array<string,array{id:string,code:string}> */
    public function terms(array $codes): array;

    /**
     * Students a phase-1 import of the same source created, by lower-case source ID.
     * @param list<string> $keys
     * @return array<string,list<array<string,mixed>>>
     */
    public function importedStudents(string $source, array $keys): array;

    /** @param list<string> $ids @return array<string,string> institutional ID to student */
    public function studentsByInstitutionalId(#[\SensitiveParameter] array $ids): array;

    /** A chart account by code, any letter case. @return array<string,string>|null */
    public function ledgerAccount(string $code): ?array;

    /** @param list<string> $keys lower-case @return array<string,list<array<string,mixed>>> */
    public function bySource(string $source, array $keys): array;

    /**
     * Open or verified imported balances and existing accounts for these students, keyed student|term.
     * @param list<string> $students
     * @return array{imported:array<string,int>,accounts:array<string,array{id:string,currency:string}>}
     */
    public function positions(array $students): array;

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

    /** The student's account for a term, if one is open. @return array{id:string,currency:string}|null */
    public function account(EntityId $student, EntityId $term): ?array;

    /** The student's current account balances with their terms. @return list<array<string,mixed>> */
    public function balances(EntityId $student): array;
}
