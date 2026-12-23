<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reads back an accepted Pell cash restoration or check void. */
final readonly class PellCashRecoveryReceiptQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public int $year,
        public EntityId $id,
        public int $version,
        public int $accountVersion,
        #[\SensitiveParameter] public array $input,
        #[\SensitiveParameter] public string $reason,
        public EntityId $operation,
        #[\SensitiveParameter] public string $token,
        public string $kind,
    ) {
    }

    public function __debugInfo(): array
    {
        return array_merge(get_object_vars($this), array_fill_keys(['input', 'reason', 'token'], '[redacted]'));
    }
}
