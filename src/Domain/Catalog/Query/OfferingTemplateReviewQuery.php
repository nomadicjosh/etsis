<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Domain\Catalog\ValueObject\OfferingRecipe;
use Domain\Shared\ValueObject\EntityId;

/** Review an offering template draft; records nothing. */
final readonly class OfferingTemplateReviewQuery implements Query
{
    public function __construct(
        public ?EntityId $template,
        public int $version,
        public string $name,
        public OfferingRecipe $recipe,
    ) {
    }
}
