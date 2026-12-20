<?php

declare(strict_types=1);

namespace Domain\Transfer\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Add a transfer institution under a caller-generated identifier. */
final readonly class AddTransferInstitutionCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public string $code,
        public string $name,
    ) {
    }
}
