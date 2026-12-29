<?php

declare(strict_types=1);

namespace Domain\Student\Repository;

use Domain\Shared\ValueObject\EntityId;

/** Term census dates and census enrollment snapshots: support and reporting records, never event history. */
interface TermCensusRepository
{
    /** @return array{id:string,code:string,name:string,starts_on:string,ends_on:string} */
    public function term(EntityId $term): array;

    /** @return list<array{id:string,code:string,name:string,starts_on:string,ends_on:string,census_on:?string}> */
    public function terms(string $search, int $offset, int $limit): array;

    /** Lock the term within the caller's transaction, so date changes and snapshot batches run one at a time. */
    public function lockTerm(EntityId $term): void;

    /** @return array{census_on:?string,version:int}|null */
    public function censusDate(EntityId $term): ?array;

    public function saveCensusDate(EntityId $term, ?string $censusOn, int $version, string $actor, string $at): void;

    /** Terms whose census date is before the given institution-local date and whose snapshot is not published.
     * @return list<string> */
    public function dueTerms(string $before, int $limit): array;

    /** @return array<string,mixed>|null */
    public function snapshot(EntityId $term): ?array;

    /** @param array<string,mixed> $snapshot */
    public function startSnapshot(array $snapshot): void;

    /** Students with any registration recorded for the term, including removed ones, after the cursor.
     * @return list<string> */
    public function students(EntityId $term, ?string $after, int $limit): array;

    /** @return array{pursuit_id:string,program_id:string,program_code:string,program_title:string}|null */
    public function primaryProgram(EntityId $student): ?array;

    /** Stage one student's census row once; a repeated batch keeps the first row. @param array<string,mixed> $row */
    public function stage(array $row): void;

    public function advance(string $snapshot, ?string $cursor, int $examined): void;

    /** Publish the staged rows as the term's census enrollment, all at once, and return the headcount. */
    public function publish(string $snapshot, string $at): int;

    /** @return list<array{status:string,classification_code:?string,classification_title:?string,students:int}> */
    public function counts(string $snapshot): array;

    /** @return list<array<string,mixed>> */
    public function rows(string $snapshot, int $offset, int $limit): array;
}
