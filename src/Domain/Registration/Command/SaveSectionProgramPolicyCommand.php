<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Set the programs eligible for a section against the reviewed revision. */
final readonly class SaveSectionProgramPolicyCommand implements Command
{
    /** @param array<mixed> $programs */
    public function __construct(
        public EntityId $section,
        public array $programs,
        public string $revision,
        public bool $requireCampus = false,
    ) {
    }
}
