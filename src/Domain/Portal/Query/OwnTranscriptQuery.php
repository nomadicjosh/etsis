<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The signed-in student's academic or continuing-education transcript entries. */
final readonly class OwnTranscriptQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public bool $continuingEducation = false,
    ) {
    }
}
