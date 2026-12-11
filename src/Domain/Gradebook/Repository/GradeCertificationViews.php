<?php

declare(strict_types=1);

namespace Domain\Gradebook\Repository;

use Domain\Shared\ValueObject\EntityId;

interface GradeCertificationViews
{
    public function add(#[\SensitiveParameter] array $summary): void;

    /** @return list<array<string,mixed>> */
    public function page(EntityId $section, int $before): array;
}
