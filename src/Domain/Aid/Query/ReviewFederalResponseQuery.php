<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reviews a retained COD response and seals the confirmation proof. */
final readonly class ReviewFederalResponseQuery implements Query
{
    public function __construct(
        public EntityId $file,
        public int $version,
        #[\SensitiveParameter] public array $facts,
        #[\SensitiveParameter] public string $reason,
        public bool $web,
        public EntityId $response,
    ) {
    }

    public function __debugInfo(): array
    {
        return array_merge(get_object_vars($this), array_fill_keys(['facts', 'reason'], '[redacted]'));
    }
}
