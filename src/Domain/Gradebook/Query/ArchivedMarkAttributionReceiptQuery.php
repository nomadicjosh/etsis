<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The recorded attribution of an archived mark (an audited read). */
final readonly class ArchivedMarkAttributionReceiptQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public EntityId $enrollment,
        public string $kind,
        public EntityId $mark,
        public EntityId $operation,
    ) {
    }
}
