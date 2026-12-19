<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Domain\Catalog\ValueObject\OfferingRecipe;
use Domain\Shared\ValueObject\EntityId;

/** Create or revise an offering template under a caller-supplied operation. */
final readonly class SaveOfferingTemplateCommand implements Command
{
    public function __construct(
        public EntityId $template,
        public EntityId $operation,
        public int $version,
        public string $name,
        public OfferingRecipe $recipe,
        public string $revision,
    ) {
    }
}
