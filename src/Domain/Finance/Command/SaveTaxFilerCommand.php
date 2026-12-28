<?php

declare(strict_types=1);

namespace Domain\Finance\Command;

use Codefy\CommandBus\Command;

/** Save the institution's 1098-T filer details. */
final readonly class SaveTaxFilerCommand implements Command
{
    public function __construct(
        public int $version,
        #[\SensitiveParameter] public array $input,
    ) {
    }
}
