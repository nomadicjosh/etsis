<?php

declare(strict_types=1);

namespace Domain\Finance\Repository;

use Domain\Shared\ValueObject\EntityId;

/**
 * Reads the recorded postings and staff decisions behind 1098-T figures, and appends those decisions. Postings come
 * from the account reporting projection; nothing here changes a financial fact.
 */
interface TaxFormFigureRepository
{
    public const int PAGE = 25;
    public const int MAX_POSTINGS = 20000;

    /**
     * Students with a posting recorded or reversed between the two UTC instants, by student identifier.
     *
     * @return list<array{student_id:string,person_id:string,owner_user_id:?string,institutional_id:string,
     *     given_name:string,family_name:string}>
     */
    public function candidates(string $from, string $to, ?EntityId $after, int $limit): array;

    /** @return array{student_id:string,person_id:string,owner_user_id:?string,institutional_id:string,
     *     given_name:string,family_name:string}|null */
    public function student(EntityId $student): ?array;

    /**
     * Every posting of the students' accounts recorded before the UTC instant, with the account term.
     *
     * @param list<string> $students
     * @return array<string,list<array<string,mixed>>>
     */
    public function postings(array $students, string $before): array;

    /**
     * The latest classification of each classified manual charge on the students' accounts, keyed account:operation.
     *
     * @param list<string> $students
     * @return array<string,bool>
     */
    public function classifications(array $students): array;

    /**
     * The latest adjustment of each student for the year.
     *
     * @param list<string> $students
     * @return array<string,array{sequence:int,exclusion:?string,half_time:?bool,graduate:?bool}>
     */
    public function adjustments(array $students, int $year): array;

    /**
     * Students with a recorded load determination in one of the load bands for a term beginning in the year.
     *
     * @param list<string> $students
     * @param list<string> $bands
     * @return list<string>
     */
    public function halfTime(array $students, int $year, array $bands): array;

    /**
     * Students with a program at one of the academic levels, begun by the end of the year.
     *
     * @param list<string> $students
     * @param list<string> $levels
     * @return list<string>
     */
    public function graduate(array $students, int $year, array $levels): array;

    /** @return array{student_id:string,type:string,charge_source:?string}|null */
    public function posting(EntityId $account, EntityId $operation): ?array;

    /** @return array{sequence:int,qualified:?bool} */
    public function classification(EntityId $account, EntityId $operation): array;

    /** Appends a decision; false when another decision took the same sequence first. */
    public function classify(
        EntityId $account,
        EntityId $operation,
        int $sequence,
        bool $qualified,
        EntityId $actor,
        string $at,
        #[\SensitiveParameter] string $reason,
    ): bool;

    /** Appends an adjustment; false when another adjustment took the same sequence first. */
    public function adjust(
        EntityId $student,
        int $year,
        int $sequence,
        ?string $exclusion,
        ?bool $halfTime,
        ?bool $graduate,
        EntityId $actor,
        string $at,
        #[\SensitiveParameter] string $reason,
    ): bool;

    /** @return array{version:int,data:array<string,mixed>,updated_at:?string} */
    public function filer(): array;

    /** Saves when the stored version still equals $version; false when it moved. */
    public function saveFiler(#[\SensitiveParameter] array $data, int $version, EntityId $actor, string $at): bool;

    /** Records one filer export: its year, form count, actor, time and sealed reason. */
    public function recordExport(
        int $year,
        int $forms,
        EntityId $actor,
        string $at,
        #[\SensitiveParameter] string $reason,
    ): void;
}
