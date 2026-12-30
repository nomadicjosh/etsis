<?php

declare(strict_types=1);

namespace Domain\Import\Service;

interface CourseHistoryCsvMapper
{
    /**
     * @param array<string,int> $mapping
     * @param list<string> $required
     * @param list<string> $optional
     * @return array{headers:list<string>,rows:list<array<string,mixed>>}
     */
    public function prepare(
        #[\SensitiveParameter] string $csv,
        array $mapping,
        string $delimiter,
        array $required,
        array $optional,
    ): array;
}
