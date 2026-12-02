<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use Domain\Aid\ValueObject\FederalFile;
use Domain\Aid\ValueObject\FederalHandoff;

/** Exchange submission only. COD record acceptance and financial posting are separate decisions. */
interface FederalExchangeTransport
{
    public function name(): string;

    /** Implementations must preserve the file ID as the idempotency key and surface ambiguous delivery. */
    public function dispatch(FederalFile $file): FederalHandoff;
}
