<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** What would be sent to the assistance provider for a saved program draft. */
final readonly class ProgramAssistancePreviewQuery implements Query
{
    public function __construct(
        public EntityId $program,
    ) {
    }
}
