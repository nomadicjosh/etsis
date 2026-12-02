<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

interface FederalTransportCatalog
{
    /** @return list<string> Names of explicitly installed adapters; never URLs or class names from a browser. */
    public function available(): array;
}
