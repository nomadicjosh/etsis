<?php

declare(strict_types=1);

namespace Application\View;

use Domain\Audit\Repository\ActorDirectory;
use Domain\Shared\ValueObject\EntityId;

/**
 * Adds a display name (first name, last initial) beside each actor account reference a screen receives,
 * so screens show "Joshua P." instead of an account identifier.
 */
final readonly class ActorNames
{
    /** ActorDirectory answers at most this many accounts per lookup. */
    private const int PAGE = 20;

    public function __construct(private ActorDirectory $actors)
    {
    }

    /**
     * @param list<array<string, mixed>> $items
     * @return list<array<string, mixed>>
     */
    public function attach(array $items, string $idKey = 'actor_id', string $nameKey = 'actor_name'): array
    {
        $ids = [];
        foreach ($items as $item) {
            $id = $item[$idKey] ?? null;
            if (is_string($id) && preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/D', $id) === 1) {
                $ids[$id] = new EntityId($id);
            }
        }
        $names = [];
        foreach (array_chunk(array_values($ids), self::PAGE) as $page) {
            $names += $this->actors->names($page);
        }
        foreach ($items as &$item) {
            $id = $item[$idKey] ?? null;
            $item[$nameKey] = is_string($id) ? ($names[$id] ?? null) : null;
        }
        unset($item);
        return $items;
    }
}
