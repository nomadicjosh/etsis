<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reviews a Pell cash program return and seals a proof. */
final readonly class ReviewPellCashProgramReturnQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public int $year,
        public EntityId $id,
        public int $version,
        public int $accountVersion,
        public int $awardVersion,
        #[\SensitiveParameter] public array $input,
        #[\SensitiveParameter] public string $reason,
    ) {
    }

    public function __debugInfo(): array
    {
        return array_merge(get_object_vars($this), array_fill_keys(['input', 'reason'], '[redacted]'));
    }
}
