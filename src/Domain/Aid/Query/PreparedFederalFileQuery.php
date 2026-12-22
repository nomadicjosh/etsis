<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reads back a confirmed federal file preparation; records nothing. */
final readonly class PreparedFederalFileQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public int $year,
        public int $awardVersion,
        #[\SensitiveParameter] public array $facts,
        #[\SensitiveParameter] public string $reason,
        public EntityId $file,
        public string $document,
        public EntityId $operation,
        #[\SensitiveParameter] public string $token,
    ) {
    }

    public function __debugInfo(): array
    {
        return array_merge(get_object_vars($this), array_fill_keys(['facts', 'reason', 'token'], '[redacted]'));
    }
}
