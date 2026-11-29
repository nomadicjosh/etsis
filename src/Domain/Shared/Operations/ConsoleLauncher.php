<?php

declare(strict_types=1);

namespace Domain\Shared\Operations;

use Domain\Shared\ValueObject\EntityId;

interface ConsoleLauncher
{
    public function ready(): bool;
    public function launch(EntityId $operation): void;
}
