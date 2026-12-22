<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reviews a staged federal request file and seals the confirmation proof. */
final readonly class ReviewFederalPreparationQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public int $year,
        public int $awardVersion,
        #[\SensitiveParameter] public array $facts,
        #[\SensitiveParameter] public string $reason,
        public EntityId $file,
    ) {
    }

    public function __debugInfo(): array
    {
        return array_merge(get_object_vars($this), array_fill_keys(['facts', 'reason'], '[redacted]'));
    }
}
