<?php

declare(strict_types=1);

namespace Domain\User\ValueObject;

use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Throwable;

/** A correction to the SIS reservation, not a provider-account transfer or a new sign-in link. */
final class InstitutionalOwnershipCorrection
{
    public const array INPUT_FIELDS = ['provider', 'issuer', 'subject', 'target_person_id',
        'evidence_reference', 'verified_identity', 'reviewed_impact'];
    public const array FIELDS = ['person_id', 'owner_user_id', 'identity', 'operation_id',
        'previous_person_id', 'previous_owner_user_id', 'previous_claim', 'source_bindings', 'target_bindings',
        'source_profile', 'target_profile', 'source_user_version', 'target_user_version',
        'source_person_revision', 'target_person_revision',
        'source_account_revision', 'target_account_revision', 'settings_revision', 'unlink',
        'evidence_reference', 'verified_identity', 'reviewed_impact', 'reason', 'intent',
        'source_revision', 'review_revision'];

    public static function input(#[\SensitiveParameter] array $input, #[\SensitiveParameter] string $reason): array
    {
        self::keys($input, self::INPUT_FIELDS);
        if ($input['verified_identity'] !== true || $input['reviewed_impact'] !== true) {
            throw new InvalidArgumentException();
        }
        new EntityId($input['target_person_id']);
        new InstitutionalSubject($input['provider'], $input['issuer'], $input['subject']);
        if (str_contains($input['subject'], '@')) {
            throw new InvalidArgumentException();
        }
        self::text($input['evidence_reference'], 255);
        $reason = trim($reason);
        self::text($reason, 500);
        return [array_replace(array_fill_keys(self::INPUT_FIELDS, null), $input), $reason];
    }

    public static function intent(
        EntityId $actor,
        EntityId $source,
        #[\SensitiveParameter] array $input,
        #[\SensitiveParameter] string $reason,
    ): string {
        [$input, $reason] = self::input($input, $reason);
        return hash('sha256', json_encode([$actor->value, $source->value, $input, $reason], JSON_THROW_ON_ERROR));
    }

    public static function validate(#[\SensitiveParameter] array $data): void
    {
        try {
            self::keys($data, self::FIELDS);
            foreach (
                ['person_id', 'owner_user_id', 'operation_id', 'previous_person_id',
                'previous_owner_user_id'] as $key
            ) {
                new EntityId($data[$key]);
            }
            if (
                $data['person_id'] === $data['previous_person_id']
                || $data['owner_user_id'] === $data['previous_owner_user_id']
            ) {
                throw new InvalidArgumentException();
            }
            self::keys($data['identity'], ['provider', 'issuer', 'subject']);
            new InstitutionalSubject(...$data['identity']);
            self::input(self::request($data), $data['reason']);
            if ($data['reason'] !== trim($data['reason'])) {
                throw new InvalidArgumentException();
            }
            self::reference($data['previous_claim'], false);
            self::reference($data['source_bindings'], true);
            self::reference($data['target_bindings'], true);
            if ($data['unlink'] !== null) {
                self::reference($data['unlink'], false);
            }
            foreach (['source' => 'previous_person_id', 'target' => 'person_id'] as $prefix => $person) {
                $profile = $data[$prefix . '_profile'];
                self::keys($profile, ['person_id', 'core_version', 'history_recorded', 'earlier_history_unknown']);
                if (
                    $profile['person_id'] !== $data[$person] || !is_int($profile['core_version'])
                    || $profile['core_version'] < 0 || !is_bool($profile['history_recorded'])
                    || $profile['history_recorded'] !== ($profile['core_version'] > 0)
                    || !is_bool($profile['earlier_history_unknown'])
                    || !is_int($data[$prefix . '_user_version']) || $data[$prefix . '_user_version'] < 1
                ) {
                    throw new InvalidArgumentException();
                }
            }
            foreach (
                ['source_person_revision', 'target_person_revision',
                'source_account_revision', 'target_account_revision', 'settings_revision',
                'intent', 'source_revision', 'review_revision'] as $key
            ) {
                self::hash($data[$key]);
            }
            if (
                $data['source_revision'] !== self::sourceRevision($data)
                || $data['review_revision'] !== hash('sha256', $data['intent'] . ':' . $data['source_revision'])
            ) {
                throw new InvalidArgumentException();
            }
        } catch (Throwable) {
            throw new CorruptHistoryException();
        }
    }

    public static function request(#[\SensitiveParameter] array $data): array
    {
        return ['provider' => $data['identity']['provider'], 'issuer' => $data['identity']['issuer'],
            'subject' => $data['identity']['subject'], 'target_person_id' => $data['person_id'],
            'evidence_reference' => $data['evidence_reference'], 'verified_identity' => $data['verified_identity'],
            'reviewed_impact' => $data['reviewed_impact']];
    }

    /** Fixed value ordering survives canonical JSON object-key ordering without weakening string identity. */
    public static function sourceRevision(#[\SensitiveParameter] array $data): string
    {
        $profile = static fn(array $p): array => [$p['person_id'], $p['core_version'],
            $p['history_recorded'], $p['earlier_history_unknown']];
        $reference = static fn(array $r): array => [$r['version'], $r['event_id'], $r['hash'], $r['operation_id']];
        return hash('sha256', json_encode([
            new InstitutionalSubject(...$data['identity'])->fields(),
            $data['previous_person_id'], $data['previous_owner_user_id'], $data['person_id'], $data['owner_user_id'],
            $data['source_person_revision'], $data['target_person_revision'],
            $profile($data['source_profile']), $data['source_user_version'], $data['source_account_revision'],
            $profile($data['target_profile']), $data['target_user_version'], $data['target_account_revision'],
            $reference($data['source_bindings']), $reference($data['target_bindings']),
            $reference($data['previous_claim']), $data['settings_revision'],
        ], JSON_THROW_ON_ERROR));
    }

    private static function reference(#[\SensitiveParameter] array $reference, bool $empty): void
    {
        self::keys($reference, ['version', 'event_id', 'hash', 'operation_id']);
        if (
            !is_int($reference['version']) || $reference['version'] < ($empty ? 0 : 1)
            || $reference['version'] > 2000
        ) {
            throw new InvalidArgumentException();
        }
        if ($reference['version'] === 0) {
            if ($reference['event_id'] !== null || $reference['hash'] !== null || $reference['operation_id'] !== null) {
                throw new InvalidArgumentException();
            }
        } else {
            new EntityId($reference['event_id']);
            new EntityId($reference['operation_id']);
            self::hash($reference['hash']);
        }
    }

    private static function hash(mixed $value): void
    {
        if (!is_string($value) || preg_match('/^[a-f0-9]{64}$/D', $value) !== 1) {
            throw new InvalidArgumentException();
        }
    }

    private static function text(#[\SensitiveParameter] mixed $value, int $maximum): void
    {
        if (
            !is_string($value) || $value === '' || trim($value) !== $value
            || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value) > $maximum
            || preg_match('/[\x00-\x1f\x7f]/u', $value)
        ) {
            throw new InvalidArgumentException();
        }
    }

    private static function keys(#[\SensitiveParameter] array $data, array $fields): void
    {
        $keys = array_keys($data);
        sort($keys);
        sort($fields);
        if ($keys !== $fields) {
            throw new InvalidArgumentException();
        }
    }
}
