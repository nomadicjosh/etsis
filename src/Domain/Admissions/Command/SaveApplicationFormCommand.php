<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Save a draft form; a new form takes the caller's identifier so it can be read back. */
final readonly class SaveApplicationFormCommand implements Command
{
    public function __construct(
        public ?EntityId $form,
        public EntityId $newForm,
        public ?EntityId $program,
        public string $name,
        public array $fields,
        public ?int $version,
        public ?EntityId $academicLevel,
        public array $layout,
    ) {
    }
}
