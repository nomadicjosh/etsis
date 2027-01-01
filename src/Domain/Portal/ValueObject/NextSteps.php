<?php

declare(strict_types=1);

namespace Domain\Portal\ValueObject;

use InvalidArgumentException;

/**
 * A short, prioritized list of what the signed-in person can do next. Items carry a code and plain
 * parameters; the portal turns them into translated sentences. Nothing here is a decision or a record.
 */
final readonly class NextSteps
{
    public const string DEADLINE = 'deadline';
    public const string ACTION = 'action';
    public const string INFO = 'info';
    public const int SHOWN = 10;
    /** Areas in the order the portal lists them when priority and deadline tie. */
    public const array AREAS = [
        'applications', 'holds', 'waitlists', 'registration', 'accounts', 'aid', 'fees', 'agreements', 'transcripts',
        'advising', 'profile',
    ];
    private const string INSTANT = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(Z|[+-]\d{2}:\d{2})$/D';
    private const string DATE = '/^\d{4}-\d{2}-\d{2}$/D';
    /** A portal page of the signed-in person's own, optionally naming one of their fees to open. */
    private const string OWN_LINK = '~^/portal/(student/[a-z]+/|apply/)(\?fee=[0-7][0-9A-HJKMNP-TV-Z]{25})?$~D';
    /** The owner's own email verification page, the one other link a step may carry. */
    private const string VERIFY_EMAIL = '/portal/verify-email/';
    private const array RANK = [self::DEADLINE => 0, self::ACTION => 1, self::INFO => 2];
    private const array LINKS = [
        'applications' => '/portal/student/applications/',
        'holds' => '/portal/student/grades/',
        'waitlists' => '/portal/student/registration/',
        'registration' => '/portal/student/registration/',
        'accounts' => '/portal/student/accounts/',
        'aid' => '/portal/student/accounts/',
        'agreements' => '/portal/student/agreements/',
        'fees' => '/portal/student/transcripts/',
        'advising' => '/portal/student/progress/',
        'transcripts' => '/portal/student/transcripts/',
        'profile' => '/portal/student/profile/',
    ];

    /**
     * @param string $priority One of DEADLINE, ACTION or INFO. A deadline item must carry a due value.
     * @param array{at:string}|array{on:string}|null $due An instant (UTC ISO 8601) or a calendar date.
     * @param array<string, string|int> $params Plain display values only.
     * @return array<string, mixed>
     */
    public static function item(
        string $area,
        string $code,
        string $priority,
        array $params = [],
        ?array $due = null,
        ?string $link = null,
    ): array {
        if (
            !isset(self::LINKS[$area]) || !isset(self::RANK[$priority])
            || preg_match('/^[a-z][a-z_]{1,47}$/D', $code) !== 1
            || ($priority === self::DEADLINE && $due === null)
            || ($link !== null && $link !== self::VERIFY_EMAIL && preg_match(self::OWN_LINK, $link) !== 1)
        ) {
            throw new InvalidArgumentException('Invalid next step.');
        }
        foreach ($params as $key => $value) {
            if (!is_string($key) || preg_match('/^[a-z][a-z_]{0,31}$/D', $key) !== 1 || $key === 'reason') {
                throw new InvalidArgumentException('Invalid next step detail.');
            }
            if (!is_int($value) && !is_string($value)) {
                throw new InvalidArgumentException('Invalid next step detail.');
            }
        }
        if ($due !== null) {
            $valid = match (array_keys($due)) {
                ['at'] => is_string($due['at']) && preg_match(self::INSTANT, $due['at']) === 1,
                ['on'] => is_string($due['on']) && preg_match(self::DATE, $due['on']) === 1,
                default => false,
            };
            if (!$valid) {
                throw new InvalidArgumentException('Invalid next step date.');
            }
        }
        return [
            'area' => $area,
            'code' => $code,
            'priority' => $priority,
            'due' => $due,
            'link' => $link ?? self::LINKS[$area],
            'params' => $params,
        ];
    }

    /** @return array<string, mixed> */
    public static function unavailable(string $area): array
    {
        return self::item($area, 'unavailable', self::INFO);
    }

    /**
     * Deadlines first (soonest first), then other actions, then information; ties keep area order.
     *
     * @param list<array<string, mixed>> $items
     * @return array{items: list<array<string, mixed>>, more: int}
     */
    public static function arrange(array $items): array
    {
        $order = array_flip(self::AREAS);
        $keyed = [];
        foreach (array_values($items) as $index => $item) {
            $keyed[] = [
                self::RANK[$item['priority']],
                self::instant($item['due']),
                $order[$item['area']],
                $index,
                $item,
            ];
        }
        usort($keyed, static fn(array $a, array $b): int => array_slice($a, 0, 4) <=> array_slice($b, 0, 4));
        $sorted = array_column($keyed, 4);
        return [
            'items' => array_slice($sorted, 0, self::SHOWN),
            'more' => max(0, count($sorted) - self::SHOWN),
        ];
    }

    /** A sortable UTC instant; dated items sort at the end of their day, undated items last. */
    private static function instant(?array $due): string
    {
        if ($due === null) {
            return '9999-12-31T23:59:59Z';
        }
        if (isset($due['on'])) {
            return $due['on'] . 'T23:59:59Z';
        }
        return new \DateTimeImmutable($due['at'])->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }
}
