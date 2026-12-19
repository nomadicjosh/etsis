<?php

declare(strict_types=1);

namespace Domain\Shared\ValueObject;

/**
 * How screens name the account that recorded something: first name and last initial, such as "Joshua P.".
 * Attribution itself stays the original account identity; this is display only.
 */
final readonly class ActorName
{
    public static function short(?string $first, ?string $last): ?string
    {
        $first = trim((string) $first);
        $last = trim((string) $last);
        $initial = $last === '' ? '' : mb_strtoupper(mb_substr($last, 0, 1)) . '.';
        $name = trim($first . ' ' . $initial);
        return $name === '' ? null : $name;
    }
}
