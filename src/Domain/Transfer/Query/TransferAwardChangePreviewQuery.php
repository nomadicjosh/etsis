<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transfer\ValueObject\AwardChange;

/** Preview a transfer award correction and seal its review proof. */
final readonly class TransferAwardChangePreviewQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $award,
        #[\SensitiveParameter] public AwardChange $change,
    ) {
    }
}
