<?php

declare(strict_types=1);

namespace Domain\Transcript\Command;

use Codefy\CommandBus\Command;
use Domain\Transcript\ValueObject\TranscriptHoldRules;
use Domain\Transcript\ValueObject\TranscriptStandingPresentation;

/** Saves the transcript release-check setup at the expected revision. */
final readonly class SaveTranscriptReleasePolicyCommand implements Command
{
    public function __construct(
        public int $revision,
        /** @var array<mixed> */ public array $checks,
        public bool $includeStanding,
        /** @var array<mixed>|null */ public ?array $standingDefinitions,
        public TranscriptStandingPresentation $standingPresentation,
        /** Null keeps the saved hold rules. */
        public ?TranscriptHoldRules $holdRules = null,
    ) {
    }
}
