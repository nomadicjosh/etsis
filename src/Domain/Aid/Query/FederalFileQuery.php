<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reads one federal file record. */
final readonly class FederalFileQuery implements Query
{
    public function __construct(
        public EntityId $file,
        public int $before,
    ) {
    }
}
