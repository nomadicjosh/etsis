<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The unofficial transcript choices for a staff reader or the signed-in owner. */
final readonly class UnofficialTranscriptChoicesQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public bool $staff,
        public bool $continuingEducation,
        /** @var list<string> */ public array $assignments = [],
    ) {
    }
}
