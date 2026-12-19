<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Publish the reviewed course definition as a new historical version. */
final readonly class PublishCourseDefinitionCommand implements Command
{
    public function __construct(
        public EntityId $course,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
