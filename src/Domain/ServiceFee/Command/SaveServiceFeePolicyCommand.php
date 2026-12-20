<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Command;

use Codefy\CommandBus\Command;

/** Publish the next revision of a fee policy. */
final readonly class SaveServiceFeePolicyCommand implements Command
{
    public function __construct(
        public string $purpose,
        public int $version,
        public int $minor,
        public string $currency,
        public bool $waivers,
    ) {
    }
}
