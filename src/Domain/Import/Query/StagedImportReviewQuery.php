<?php

declare(strict_types=1);

namespace Domain\Import\Query;

use Codefy\QueryBus\Query;
use Domain\Import\ValueObject\ImportReviewSecret;
use Domain\Shared\ValueObject\EntityId;

/** Reads back a staged import review and seals its submission proof; records nothing. */
final readonly class StagedImportReviewQuery implements Query
{
    public function __construct(
        public EntityId $id,
        #[\SensitiveParameter] public ImportReviewSecret $secret,
        public string $target,
        #[\SensitiveParameter] public array $preview,
    ) {
    }

    public function __debugInfo(): array
    {
        return array_merge(get_object_vars($this), ['secret' => '[redacted]', 'preview' => '[redacted]']);
    }
}
