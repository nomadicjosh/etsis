<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Submit an application under the caller's submission identifier. */
final readonly class SubmitApplicationCommand implements Command
{
    public function __construct(
        public EntityId $submission,
        public EntityId $form,
        public EntityId $person,
        public EntityId $term,
        #[\SensitiveParameter] public array $answers,
        public ?EntityId $program = null,
    ) {
    }
}
