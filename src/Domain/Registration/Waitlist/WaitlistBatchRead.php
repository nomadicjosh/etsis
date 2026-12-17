<?php

declare(strict_types=1);

namespace Domain\Registration\Waitlist;

use Domain\Shared\ValueObject\EntityId;

/** One locked section within a coordinated registration. The batch verifies full history before commit. */
final class WaitlistBatchRead
{
    public ?SectionWaitlist $root = null;
    public ?string $headHash = null;

    public function __construct(public readonly EntityId $section)
    {
    }

    public function __debugInfo(): array
    {
        return ['section' => $this->section->value];
    }
}
