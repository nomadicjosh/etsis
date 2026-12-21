<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Publishes reviewed standing proposal rules under the caller’s publication id. */
final readonly class PublishStandingProposalPolicyCommand implements Command
{
    public function __construct(
        public EntityId $publication,
        public array $rules,
        public int $version,
        #[\SensitiveParameter] public string $reason,
        #[\SensitiveParameter] public string $reviewToken,
    ) {
    }
}
