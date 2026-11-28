<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

interface IsirInbox
{
    public function authorize(): void;
    /** Server-only extraction; raw source and tax data must never enter import artifacts. */
    public function extract(#[\SensitiveParameter] string $file, string $reference, int $awardYear): array;
    public function admit(array $source): void;
}
