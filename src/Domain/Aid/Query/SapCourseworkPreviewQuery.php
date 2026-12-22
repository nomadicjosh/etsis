<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Previews the coursework a SAP assessment would count. */
final readonly class SapCourseworkPreviewQuery implements Query
{
    public function __construct(
        public EntityId $student,
        #[\SensitiveParameter] public array $input,
    ) {
    }
}
