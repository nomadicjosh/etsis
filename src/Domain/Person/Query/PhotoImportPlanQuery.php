<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;

/** How each file in a photo archive matches, without staging anything. */
final readonly class PhotoImportPlanQuery implements Query
{
    public function __construct(
        #[\SensitiveParameter] public string $bytes,
        public string $filename,
        public string $match,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
