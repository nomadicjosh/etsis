<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reads back a confirmed Pell paid allocation; audits the receipt read. */
final readonly class ConfirmedPellPaidAllocationQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public int $year,
        public int $version,
        #[\SensitiveParameter] public array $input,
        #[\SensitiveParameter] public string $reason,
        public EntityId $operation,
        #[\SensitiveParameter] public string $token,
    ) {
    }

    public function __debugInfo(): array
    {
        return array_merge(get_object_vars($this), array_fill_keys(['input', 'reason', 'token'], '[redacted]'));
    }
}
