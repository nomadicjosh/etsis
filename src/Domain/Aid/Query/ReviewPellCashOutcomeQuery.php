<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reviews a Pell cash payment outcome and seals a proof. */
final readonly class ReviewPellCashOutcomeQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public int $year,
        public EntityId $id,
        public int $version,
        #[\SensitiveParameter] public array $action,
        #[\SensitiveParameter] public string $reason,
    ) {
    }

    public function __debugInfo(): array
    {
        return array_merge(get_object_vars($this), array_fill_keys(['action', 'reason'], '[redacted]'));
    }
}
