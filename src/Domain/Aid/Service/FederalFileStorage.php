<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Aid\ValueObject\FederalFile;
use Domain\Shared\ValueObject\EntityId;

/** Infrastructure custody only. Authoritative decisions and access audits belong to the protected journal. */
interface FederalFileStorage
{
    /** Immutable and idempotent: an existing ID can only retain the exact original bytes and metadata. */
    public function retain(FederalFile $file): void;

    /** Application callers must authorize and audit every read before returning any bytes to an operator. */
    public function read(EntityId $id): FederalFile;
}
