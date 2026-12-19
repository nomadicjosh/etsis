<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Publish the reviewed drop policy. */
final readonly class PublishDropPolicyCommand implements Command
{
    public function __construct(
        public EntityId $term,
        #[\SensitiveParameter] public string $token,
        public ?EntityId $section = null,
    ) {
    }
}
