<?php

declare(strict_types=1);

namespace Domain\Portal\Service;

use Domain\AcademicCalendar\Repository\AcademicCalendarRepository;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\ValueObject\EntityId;

/**
 * Display names for terms in next steps ("Fall 2026" rather than "2026FA"). The academic calendar keeps a
 * term's name beside its code; a term without a recorded name, or one that cannot be found, shows its code.
 */
final class TermNames
{
    /** @var array<string, string> */
    private array $names = [];

    public function __construct(private readonly AcademicCalendarRepository $calendar)
    {
    }

    public function label(?string $term, string $code): string
    {
        if ($term === null || $term === '') {
            return $code;
        }
        if (!array_key_exists($term, $this->names)) {
            try {
                $this->names[$term] = trim((string) ($this->calendar->term(new EntityId($term))['name'] ?? ''));
            } catch (RecordNotFoundException) {
                $this->names[$term] = '';
            }
        }
        return $this->names[$term] === '' ? $code : $this->names[$term];
    }
}
