<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Add a course to the registrar catalog under the identifier the caller chose. */
final readonly class AddCourseCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public string $code,
        public string $title,
        public int $creditsMilli,
    ) {
    }
}
