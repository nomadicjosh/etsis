<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\ValueObject;

use Domain\Shared\EventSourcing\CorruptHistoryException;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/**
 * Optional caps on how many pass/fail or transfer credits count toward one course group's credit total.
 *
 * Pass/fail credit is earned credit whose retained grade definition passes but is outside GPA, such as P, S or
 * CR. The classification comes from the grade definition retained with the work, never from its letters.
 * Transfer credit is the recorded origin of the award. Credit above a cap stays earned and may count
 * elsewhere; it only stops counting toward this group's total. Single-category credit is counted before
 * credit that is both pass/fail and transfer, so the counted amount does not depend on placement order.
 */
final readonly class GroupCreditLimits
{
    public const string PASS_FAIL = 'max_pass_fail_credits_milli';
    public const string TRANSFER = 'max_transfer_credits_milli';
    public const array KEYS = [self::PASS_FAIL, self::TRANSFER];
    public const int MAXIMUM_MILLI = 9999999;

    public function __construct(
        public ?int $passFailMilli,
        public ?int $transferMilli,
        public ?int $publishedPassFailMilli = null,
        public ?int $publishedTransferMilli = null,
    ) {
        foreach ([$passFailMilli, $transferMilli, $publishedPassFailMilli, $publishedTransferMilli] as $value) {
            if ($value !== null && ($value < 0 || $value > self::MAXIMUM_MILLI)) {
                throw new CorruptHistoryException();
            }
        }
    }

    /**
     * Validate the optional caps of a group definition. Present only when set, so earlier definitions keep
     * their original bytes and meaning.
     * @param array<string,mixed> $definition
     */
    public static function validate(array $definition): void
    {
        foreach (self::KEYS as $key) {
            if (!array_key_exists($key, $definition)) {
                continue;
            }
            $value = $definition[$key];
            if (!is_int($value) || $value < 0 || $value > self::MAXIMUM_MILLI) {
                throw new InvalidArgumentException(trans(
                    'Enter a pass/fail or transfer credit limit of zero or more credits, or leave it blank.'
                ));
            }
            if (($definition['requirement_type'] ?? null) !== 'credits') {
                throw new InvalidArgumentException(trans(
                    'Pass/fail and transfer credit limits apply only to groups that require credits.'
                ));
            }
        }
    }

    /** Publication requires each cap to be below the group's credit total, or it would limit nothing. */
    public static function assertPublishable(array $definition): void
    {
        foreach (self::KEYS as $key) {
            if (array_key_exists($key, $definition) && $definition[$key] >= $definition['min_credits_milli']) {
                throw new InvalidArgumentException(trans(
                    'A pass/fail or transfer credit limit must be below the group credit total. ' .
                    'Leave it blank for no limit.'
                ));
            }
        }
    }

    /**
     * Effective caps after approved raises, or null when the published group has no cap.
     * @param array<string,mixed> $published The retained group definition.
     * @param array<string,mixed> $effective The student's effective group requirements.
     */
    public static function fromGroup(array $published, array $effective): ?self
    {
        if (!array_key_exists(self::PASS_FAIL, $published) && !array_key_exists(self::TRANSFER, $published)) {
            return null;
        }
        $value = static function (string $key) use ($published, $effective): ?int {
            if (!array_key_exists($key, $published)) {
                return null;
            }
            $raised = $effective[$key] ?? $published[$key];
            if (!is_int($raised) || !is_int($published[$key]) || $raised < $published[$key]) {
                throw new CorruptHistoryException();
            }
            return $raised;
        };
        return new self(
            $value(self::PASS_FAIL),
            $value(self::TRANSFER),
            $published[self::PASS_FAIL] ?? null,
            $published[self::TRANSFER] ?? null,
        );
    }

    /** @return array{pass_fail:?int,transfer:?int} */
    public function caps(): array
    {
        return ['pass_fail' => $this->passFailMilli, 'transfer' => $this->transferMilli];
    }

    /**
     * Earned credit of one placement option split into capped categories. Uncapped categories count as
     * ordinary credit.
     * @param list<array<string,mixed>> $work Verified current work in the option.
     * @return array{pass_fail:int,transfer:int,both:int}
     */
    public function categories(#[\SensitiveParameter] array $work): array
    {
        $amounts = ['pass_fail' => 0, 'transfer' => 0, 'both' => 0];
        foreach ($work as $item) {
            $earned = $item['completed_milli'] ?? null;
            $grade = $item['grade'] ?? null;
            if (!is_int($earned) || $earned < 0 || !is_array($grade) || !is_bool($grade['passes'] ?? null)) {
                throw new CorruptHistoryException();
            }
            $passFail = $this->passFailMilli !== null && $grade['passes'] && ($grade['counts_gpa'] ?? null) === false;
            $transfer = $this->transferMilli !== null && ($item['credit_type'] ?? null) === 'transfer';
            $category = $passFail && $transfer ? 'both' : ($passFail ? 'pass_fail' : ($transfer ? 'transfer' : null));
            if ($category !== null) {
                $amounts[$category] += $earned;
            }
        }
        return $amounts;
    }

    /**
     * Credit that counts from category totals: ordinary credit plus single-category credit up to each cap, then
     * credit that is both, within what remains of both caps.
     * @param array{pass_fail?:?int,transfer?:?int} $caps
     * @return array{counted:int,pass_fail:int,transfer:int}
     */
    public static function count(int $total, int $passFail, int $transfer, int $both, array $caps): array
    {
        $passFailCap = $caps['pass_fail'] ?? null;
        $transferCap = $caps['transfer'] ?? null;
        $countedPassFail = $passFailCap === null ? $passFail : min($passFail, $passFailCap);
        $countedTransfer = $transferCap === null ? $transfer : min($transfer, $transferCap);
        $countedBoth = min(
            $both,
            $passFailCap === null ? PHP_INT_MAX : $passFailCap - $countedPassFail,
            $transferCap === null ? PHP_INT_MAX : $transferCap - $countedTransfer,
        );
        $ordinary = $total - $passFail - $transfer - $both;
        if ($ordinary < 0) {
            throw new CorruptHistoryException();
        }
        return [
            'counted' => $ordinary + $countedPassFail + $countedTransfer + $countedBoth,
            'pass_fail' => $countedPassFail + $countedBoth,
            'transfer' => $countedTransfer + $countedBoth,
        ];
    }

    /**
     * Validate a retained explanation before showing it to a reader; anything unexpected is corrupt history.
     * @return array<string,mixed>
     */
    public static function explanation(mixed $value): array
    {
        $top = ['status', 'placed_credits_milli', 'counted_credits_milli', 'pass_fail', 'transfer'];
        if (
            !is_array($value) || array_diff(array_keys($value), $top) !== []
            || !in_array($value['status'] ?? null, ['within', 'surplus_not_counted', 'not_evaluated', 'limited'], true)
            || (!isset($value['pass_fail']) && !isset($value['transfer']))
        ) {
            throw new CorruptHistoryException();
        }
        foreach (['placed_credits_milli', 'counted_credits_milli'] as $key) {
            if (array_key_exists($key, $value) && (!is_int($value[$key]) || $value[$key] < 0)) {
                throw new CorruptHistoryException();
            }
        }
        $keys = ['limit_milli', 'published_milli', 'adjusted', 'eligible_milli', 'placed_milli', 'counted_milli'];
        foreach (['pass_fail', 'transfer'] as $category) {
            if (!array_key_exists($category, $value)) {
                continue;
            }
            $entry = $value[$category];
            if (
                !is_array($entry) || count($entry) !== count($keys) || array_diff(array_keys($entry), $keys) !== []
                || !is_bool($entry['adjusted'])
            ) {
                throw new CorruptHistoryException();
            }
            foreach (array_diff($keys, ['adjusted']) as $key) {
                $number = $entry[$key];
                $nullable = in_array($key, ['placed_milli', 'counted_milli'], true);
                if (($number === null && !$nullable) || ($number !== null && (!is_int($number) || $number < 0))) {
                    throw new CorruptHistoryException();
                }
            }
            if ($entry['adjusted'] !== ($entry['limit_milli'] !== $entry['published_milli'])) {
                throw new CorruptHistoryException();
            }
        }
        return $value;
    }

    /**
     * Explain each cap. With a complete placement, report the placed and counted credit of each category; without
     * one, report how much eligible credit falls in each category so a binding cap can be named.
     * @param list<array{credits_milli:int,limited_credits_milli:array{pass_fail:int,transfer:int,both:int}}>|null
     *     $placed Choices placed in this group, or null when no complete placement exists.
     * @param array{pass_fail:int,transfer:int,both:int} $eligible Optimistic category totals of eligible work.
     * @return array<string,mixed>
     */
    public function review(?array $placed, array $eligible): array
    {
        $result = ['status' => $placed === null ? 'not_evaluated' : 'within'];
        $sums = null;
        $counted = null;
        if ($placed !== null) {
            $sums = ['total' => 0, 'pass_fail' => 0, 'transfer' => 0, 'both' => 0];
            foreach ($placed as $choice) {
                $sums['total'] += $choice['credits_milli'];
                foreach (['pass_fail', 'transfer', 'both'] as $category) {
                    $sums[$category] += $choice['limited_credits_milli'][$category];
                }
            }
            $counted = self::count($sums['total'], $sums['pass_fail'], $sums['transfer'], $sums['both'], $this->caps());
            $result['placed_credits_milli'] = $sums['total'];
            $result['counted_credits_milli'] = $counted['counted'];
        }
        foreach (
            ['pass_fail' => [$this->passFailMilli, $this->publishedPassFailMilli],
            'transfer' => [$this->transferMilli, $this->publishedTransferMilli]] as $category => [$cap, $published]
        ) {
            if ($cap === null) {
                continue;
            }
            $entry = [
                'limit_milli' => $cap,
                'published_milli' => $published ?? $cap,
                'adjusted' => $published !== null && $published !== $cap,
                'eligible_milli' => $eligible[$category] + $eligible['both'],
                'placed_milli' => $sums === null ? null : $sums[$category] + $sums['both'],
                'counted_milli' => $counted === null ? null : $counted[$category],
            ];
            if ($entry['placed_milli'] !== null && $entry['placed_milli'] > $entry['counted_milli']) {
                $result['status'] = 'surplus_not_counted';
            } elseif ($placed === null && $entry['eligible_milli'] > $cap && $result['status'] === 'not_evaluated') {
                $result['status'] = 'limited';
            }
            $result[$category] = $entry;
        }
        return $result;
    }
}
