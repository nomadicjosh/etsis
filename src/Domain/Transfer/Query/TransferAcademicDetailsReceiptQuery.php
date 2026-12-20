<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The receipt of confirmed academic details for a transfer award. */
final readonly class TransferAcademicDetailsReceiptQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $award,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
