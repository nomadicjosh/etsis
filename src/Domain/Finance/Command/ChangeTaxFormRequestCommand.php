<?php

declare(strict_types=1);

namespace Domain\Finance\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Open or cancel a tax form request, or record the office outcome; the caller supplies the request reference. */
final readonly class ChangeTaxFormRequestCommand implements Command
{
    public function __construct(
        public EntityId $student,
        public EntityId $id,
        public int $year,
        public string $kind,
        public string $action,
        public bool $staff,
    ) {
    }
}
