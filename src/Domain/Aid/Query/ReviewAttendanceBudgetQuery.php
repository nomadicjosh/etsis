<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reviews an attendance budget and seals the confirmation proof. */
final readonly class ReviewAttendanceBudgetQuery implements Query
{
    public function __construct(
        public ?EntityId $id,
        public int $version,
        public ?EntityId $account,
        #[\SensitiveParameter] public array $input,
        #[\SensitiveParameter] public string $reason,
    ) {
    }

    public function __debugInfo(): array
    {
        return array_merge(get_object_vars($this), array_fill_keys(['input', 'reason'], '[redacted]'));
    }
}
