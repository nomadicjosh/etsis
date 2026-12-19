<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Consented section readiness suggestions; records metadata-only consent evidence. */
final readonly class SectionAssistanceSuggestionQuery implements Query
{
    public function __construct(
        public EntityId $section,
        public bool $consent,
        public string $revision,
    ) {
    }
}
