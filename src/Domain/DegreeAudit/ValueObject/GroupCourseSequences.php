<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\ValueObject;

use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/**
 * Required course order within one course group: the first course must be completed in an earlier term than
 * the second, or in the same term when the institution allows it.
 *
 * Order comes from recorded chronology only: the retained instructional period of institutional work, and the
 * source period and actual completion date of a transfer award. A missing or overlapping period is never
 * guessed; it stays in review. The rule decides whether the second course's work can count in this group.
 * It never changes the award itself.
 */
final readonly class GroupCourseSequences
{
    public const int MAXIMUM = 20;
    public const string MET = 'met';
    public const string NOT_FOLLOWED = 'not_followed';
    public const string UNKNOWN = 'unknown';

    /**
     * @param array<string,mixed> $definition A group definition holding `sequences` and `courses`.
     */
    public static function validate(array $definition): void
    {
        $sequences = $definition['sequences'];
        if (
            !is_array($sequences) || !array_is_list($sequences) || $sequences === []
            || count($sequences) > self::MAXIMUM
        ) {
            self::invalid();
        }
        $courses = array_fill_keys(array_column($definition['courses'] ?? [], 'course_id'), true);
        $ids = [];
        $pairs = [];
        $edges = [];
        foreach ($sequences as $sequence) {
            if (
                !is_array($sequence)
                || count($sequence) !== 4
                || array_diff(array_keys($sequence), ['id', 'first_course_id', 'then_course_id', 'same_term']) !== []
                || !is_string($sequence['id'])
                || !is_string($sequence['first_course_id'])
                || !is_string($sequence['then_course_id'])
                || !is_bool($sequence['same_term'])
            ) {
                self::invalid();
            }
            new EntityId($sequence['id']);
            $first = $sequence['first_course_id'];
            $then = $sequence['then_course_id'];
            if (!isset($courses[$first]) || !isset($courses[$then])) {
                throw new InvalidArgumentException(trans(
                    'Choose both sequence courses from this group, or remove the sequence before removing a course.'
                ));
            }
            if ($first === $then || isset($ids[$sequence['id']]) || isset($pairs[$first . ':' . $then])) {
                throw new InvalidArgumentException(trans(
                    'Each course sequence needs two different courses and may be listed only once.'
                ));
            }
            $ids[$sequence['id']] = true;
            $pairs[$first . ':' . $then] = true;
            $edges[$first][] = $then;
        }
        // A cycle would require each course to come before itself.
        $state = [];
        $visit = static function (string $course) use (&$visit, &$state, $edges): void {
            $state[$course] = 1;
            foreach ($edges[$course] ?? [] as $next) {
                if (($state[$next] ?? 0) === 1) {
                    throw new InvalidArgumentException(trans(
                        'These course sequences form a loop. Each course must come before the next one only once.'
                    ));
                }
                if (!isset($state[$next])) {
                    $visit($next);
                }
            }
            $state[$course] = 2;
        };
        foreach (array_keys($edges) as $course) {
            if (!isset($state[$course])) {
                $visit((string) $course);
            }
        }
    }

    /**
     * Whether one placed attempt of the second course follows the required order.
     * @param array<string,mixed>|null $then Recorded period of the second course's attempt.
     * @param list<array<string,mixed>|null> $firsts Recorded periods of every completed attempt of the first course.
     */
    public static function evaluate(?array $then, array $firsts, bool $sameTerm): string
    {
        $unknown = false;
        foreach ($firsts as $first) {
            $order = self::order($first, $then);
            if ($order === 'earlier' || ($order === 'same' && $sameTerm)) {
                return self::MET;
            }
            if ($order === 'unknown') {
                $unknown = true;
            }
        }
        return $unknown ? self::UNKNOWN : self::NOT_FOLLOWED;
    }

    /**
     * @param array<string,mixed>|null $first
     * @param array<string,mixed>|null $then
     */
    private static function order(?array $first, ?array $then): string
    {
        if ($first === null || $then === null) {
            return 'unknown';
        }
        foreach ([$first, $then] as $period) {
            foreach (['term_id', 'starts_on', 'ends_on'] as $key) {
                if (!array_key_exists($key, $period)) {
                    throw new CorruptHistoryException();
                }
            }
        }
        if ($first['term_id'] !== null && $first['term_id'] === $then['term_id']) {
            return 'same';
        }
        if ($first['ends_on'] !== null && $then['starts_on'] !== null && $first['ends_on'] < $then['starts_on']) {
            return 'earlier';
        }
        if ($first['starts_on'] !== null && $then['ends_on'] !== null && $first['starts_on'] > $then['ends_on']) {
            return 'later';
        }
        return 'unknown';
    }

    /**
     * Validate retained sequence explanations before showing them to a reader.
     * @return list<array<string,mixed>>
     */
    public static function explanations(mixed $value): array
    {
        if (!is_array($value) || !array_is_list($value) || count($value) > self::MAXIMUM) {
            throw new CorruptHistoryException();
        }
        $keys = ['id', 'first_code', 'first_title', 'then_code', 'then_title', 'same_term', 'status'];
        foreach ($value as $row) {
            if (
                !is_array($row) || count($row) !== count($keys) || array_diff(array_keys($row), $keys) !== []
                || !is_bool($row['same_term'])
                || !in_array($row['status'], ['met', 'not_followed', 'needs_review', 'not_applicable', 'waived'], true)
            ) {
                throw new CorruptHistoryException();
            }
            foreach (['id', 'first_code', 'first_title', 'then_code', 'then_title'] as $key) {
                if (!is_string($row[$key])) {
                    throw new CorruptHistoryException();
                }
            }
        }
        return $value;
    }

    private static function invalid(): never
    {
        throw new InvalidArgumentException(trans(
            'Use at most 20 course sequences, each naming two group courses and whether the same term is allowed.'
        ));
    }
}
