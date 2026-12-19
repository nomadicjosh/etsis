<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Publish the reviewed draft version of a form. */
final readonly class PublishApplicationFormCommand implements Command
{
    public function __construct(
        public EntityId $form,
        public int $version,
    ) {
    }
}
