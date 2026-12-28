<?php

declare(strict_types=1);

namespace Domain\Transcript\Repository;

use Domain\Shared\ValueObject\EntityId;

interface TranscriptHoldRepository
{
    /** The student's account references in one currency; balances come from the accounts themselves.
     * @return list<string> */
    public function accounts(EntityId $student, string $currency): array;
}
