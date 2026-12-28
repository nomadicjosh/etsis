<?php

declare(strict_types=1);

namespace Domain\Registration\Waitlist;

use Domain\Shared\ValueObject\EntityId;

interface WaitlistRepository
{
    /** Indexed retained routing, including completed or removed requests. No event replay. */
    public function entry(EntityId $entry): ?array;
    /** Select the owner scope before decoding the indexed request. */
    public function ownedEntry(EntityId $entry, EntityId $student, EntityId $person): ?array;
    public function completedForEnrollment(
        EntityId $enrollment,
        EntityId $section,
        EntityId $student,
        EntityId $person,
    ): ?array;
    /** Caller holds the section lock before consequential reads/writes. */
    public function current(EntityId $section): ?array;
    public function active(EntityId $section): array;
    /**
     * @param array{next_due_at:string,timed_offers:int,held_offers:int} $schedule Plain scheduling facts from
     *     SectionWaitlist::schedule(), stored with the sealed state.
     */
    public function save(EntityId $section, int $expected, array $projection, ?array $entry, array $schedule): void;
    /**
     * Correct the stored scheduling facts of a verified state at $version, if they differ. The caller holds the
     * section lock. Nothing changes when the state moved on.
     *
     * @param array{next_due_at:string,timed_offers:int,held_offers:int} $schedule
     */
    public function rememberSchedule(EntityId $section, int $version, array $schedule): void;
    public function mine(EntityId $student, ?EntityId $after = null): array;
    /**
     * @return list<string> Sections with at least one waiting request, in identity order after $after (a section
     *     identity from the previous page), at most $limit.
     */
    public function sectionsWithActiveRequests(int $limit, ?string $after = null): array;
    /**
     * Sections with at least one waiting request that the scheduled offer run may have work for at $now (UTC):
     * a lottery draw or offer deadline at or before $now, unknown scheduling facts or a missing state, or a
     * seat-offering policy on a section whose capacity exceeds its counted enrollments plus recorded offers.
     * A superset of the
     * sections where a run records anything. Identity order after $after, at most $limit.
     *
     * @return list<string>
     */
    public function sectionsDue(int $limit, string $now, ?string $after = null): array;
}
