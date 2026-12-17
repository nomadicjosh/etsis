<?php

declare(strict_types=1);

namespace Application\Http\Security;

use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;

/** Public catalog hints only; never accepts a return URL or changes authorization. */
final class PortalContinuation
{
    public static function selection(array $values): array
    {
        $result = [];
        foreach (['program', 'term'] as $field) {
            if (!is_string($values[$field] ?? null)) {
                continue;
            }
            try {
                $result[$field] = new EntityId($values[$field])->value;
            } catch (InvalidArgumentException) {
                continue;
            }
        }
        return $result;
    }

    public static function fields(array $values): array
    {
        if (($values['continue'] ?? null) === 'apply') {
            return ['continue' => 'apply'] + self::selection($values);
        }
        if (($values['continue'] ?? null) !== 'registration') {
            return [];
        }
        $selection = [];
        foreach (['section', 'course', 'term'] as $field) {
            if (!array_key_exists($field, $values)) {
                continue;
            }
            if (!is_string($values[$field])) {
                return [];
            }
            try {
                $selection[$field] = new EntityId($values[$field])->value;
            } catch (InvalidArgumentException) {
                return [];
            }
        }
        return $selection === [] ? [] : ['continue' => 'registration'] + $selection;
    }

    public static function query(array $values): string
    {
        $fields = self::fields($values);
        return $fields === [] ? '' : '?' . http_build_query($fields);
    }

    public static function target(array $values): string
    {
        $fields = self::fields($values);
        if (($fields['continue'] ?? null) === 'registration') {
            unset($fields['continue']);
            return '/portal/student/registration/?' . http_build_query($fields);
        }
        $selection = self::selection($values);
        return '/portal/apply/' . ($selection === [] ? '' : '?' . http_build_query($selection));
    }
}
