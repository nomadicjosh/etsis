<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reads a retained federal file through the audited custody read. */
final readonly class FederalFileDownloadQuery implements Query
{
    public function __construct(
        public EntityId $file,
    ) {
    }
}
