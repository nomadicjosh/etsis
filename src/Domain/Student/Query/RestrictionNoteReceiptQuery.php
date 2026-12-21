<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Confirms a hold note was accepted with this text. */
final readonly class RestrictionNoteReceiptQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public EntityId $operation,
        #[\SensitiveParameter] public string $note,
    ) {
    }
}
