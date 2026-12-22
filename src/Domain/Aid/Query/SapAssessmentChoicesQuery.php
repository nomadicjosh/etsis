<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Choices for a SAP assessment form. */
final readonly class SapAssessmentChoicesQuery implements Query
{
    public function __construct(
        public string $kind,
        public ?EntityId $student = null,
        public ?EntityId $after = null,
    ) {
    }
}
