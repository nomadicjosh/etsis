<?php

declare(strict_types=1);

namespace Domain\User\Repository;

use Closure;
use Domain\Shared\ValueObject\EntityId;

/** Temporary security material only. Callers hold the shared access lock inside independently(). */
interface InstitutionalAttemptRepository
{
    /** Commit before returning; refuse an ambient transaction that could resurrect a consumed attempt. */
    public function independently(Closure $operation): mixed;
    public function add(#[\SensitiveParameter] array $row): void;
    public function forState(#[\SensitiveParameter] string $hash): ?array;
    public function forBrowser(#[\SensitiveParameter] string $hash): ?array;
    public function consume(#[\SensitiveParameter] array $row, #[\SensitiveParameter] string $expectedData): void;
    public function remove(EntityId $id): bool;
    public function countBounded(): int;
    public function expired(string $cutoff, int $limit): array;
}
