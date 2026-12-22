<?php

declare(strict_types=1);

namespace Domain\Reporting\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Creates a guided student report under the caller's id. */
final readonly class CreateStudentReportCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public string $name,
        public ?EntityId $program,
        public ?EntityId $term,
        public ?bool $active,
    ) {
    }
}
