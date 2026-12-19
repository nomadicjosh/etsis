<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Create a program under the identity the caller chose. */
final readonly class CreateCatalogProgramCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public string $code,
        public string $title,
    ) {
    }
}
