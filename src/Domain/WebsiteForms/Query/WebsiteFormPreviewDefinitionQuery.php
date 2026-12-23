<?php

declare(strict_types=1);

namespace Domain\WebsiteForms\Query;

use Codefy\QueryBus\Query;

/** Validates a draft form definition for preview; stores nothing. */
final readonly class WebsiteFormPreviewDefinitionQuery implements Query
{
    public function __construct(
        public array $definition,
    ) {
    }
}
