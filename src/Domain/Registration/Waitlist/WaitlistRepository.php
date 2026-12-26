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
    public function save(EntityId $section, int $expected, array $projection, ?array $entry): void;
    public function mine(EntityId $student, ?EntityId $after = null): array;
    /**
     * @return list<string> Sections with at least one waiting request, in identity order after $after (a section
     *     identity from the previous page), at most $limit.
     */
    public function sectionsWithActiveRequests(int $limit, ?string $after = null): array;
}
