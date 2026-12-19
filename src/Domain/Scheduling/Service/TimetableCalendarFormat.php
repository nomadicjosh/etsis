<?php

declare(strict_types=1);

namespace Domain\Scheduling\Service;

use Domain\Shared\ValueObject\EntityId;

/** Formats one owner's published timetable snapshot as a downloadable calendar file. */
interface TimetableCalendarFormat
{
    /** @param array<string, mixed> $snapshot */
    public function render(EntityId $owner, #[\SensitiveParameter] array $snapshot): string;
}
