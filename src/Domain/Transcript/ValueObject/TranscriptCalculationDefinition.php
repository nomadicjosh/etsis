<?php

declare(strict_types=1);

namespace Domain\Transcript\ValueObject;

use Domain\DegreeAudit\ValueObject\RepeatAttemptOrder;
use Domain\DegreeAudit\ValueObject\RepeatCreditPolicy;
use Domain\DegreeAudit\ValueObject\RepeatGpaPolicy;
use Domain\DegreeAudit\ValueObject\TransferGpaPolicy;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** Explicit institutional choices. Earlier absent choices are never supplied by this definition. */
final class TranscriptCalculationDefinition
{
    public const int MAX_PROFILES = 20;
    public const int MAX_BYTES = 32768;

    public static function validate(array $profiles): void
    {
        if (
            !array_is_list($profiles) || count($profiles) > self::MAX_PROFILES
            || strlen(json_encode($profiles, JSON_THROW_ON_ERROR)) > self::MAX_BYTES
        ) {
            self::invalid();
        }
        $ids = $codes = [];
        foreach ($profiles as $profile) {
            $keys = ['id', 'code', 'label', 'active', 'levels', 'repeat_credit', 'repeat_gpa', 'transfer_gpa',
                'attempt_order'];
            if (!is_array($profile) || count($profile) !== count($keys) || array_diff(array_keys($profile), $keys)) {
                self::invalid();
            }
            if (!is_string($profile['id']) || !is_string($profile['code']) || !is_string($profile['label'])) {
                self::invalid();
            }
            new EntityId($profile['id']);
            if (
                isset($ids[$profile['id']]) || isset($codes[$profile['code']])
                || preg_match('/^[A-Z][A-Z0-9._-]{0,31}$/D', $profile['code']) !== 1
                || !mb_check_encoding($profile['label'], 'UTF-8') || trim($profile['label']) !== $profile['label']
                || $profile['label'] === '' || mb_strlen($profile['label']) > 120
                || preg_match('/[\x00-\x1F\x7F]/', $profile['label']) || !is_bool($profile['active'])
                || !is_array($profile['levels']) || !array_is_list($profile['levels'])
                || count($profile['levels']) > 20
            ) {
                self::invalid();
            }
            foreach ($profile['levels'] as $level) {
                if (!is_string($level)) {
                    self::invalid();
                }
                new EntityId($level);
            }
            if (count(array_unique($profile['levels'])) !== count($profile['levels'])) {
                self::invalid();
            }
            foreach (['repeat_credit', 'repeat_gpa', 'transfer_gpa', 'attempt_order'] as $key) {
                if (!is_string($profile[$key])) {
                    self::invalid();
                }
            }
            if (
                RepeatCreditPolicy::tryFrom($profile['repeat_credit']) === null
                || RepeatGpaPolicy::tryFrom($profile['repeat_gpa']) === null
                || TransferGpaPolicy::tryFrom($profile['transfer_gpa']) === null
                || RepeatAttemptOrder::tryFrom($profile['attempt_order']) === null
            ) {
                self::invalid();
            }
            $ids[$profile['id']] = $codes[$profile['code']] = true;
        }
    }

    private static function invalid(): never
    {
        throw new ValidationException([['field' => 'profiles', 'message' => trans(
            'Use at most twenty distinct transcript calculation profiles with complete, supported choices.'
        )]]);
    }
}
