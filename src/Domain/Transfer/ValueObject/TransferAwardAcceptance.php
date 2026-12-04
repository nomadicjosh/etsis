<?php

declare(strict_types=1);

namespace Domain\Transfer\ValueObject;

use Domain\Shared\ValueObject\EntityId;

/** Command-local completion evidence, never a stored receipt or an HTTP response. */
final readonly class TransferAwardAcceptance
{
    public function __construct(
        public EntityId $credit,
        public EntityId $award,
        public EntityId $decision,
        public int $version,
        public EntityId $openingOperation,
        #[\SensitiveParameter] public ?array $newSources,
    ) {
    }
}
