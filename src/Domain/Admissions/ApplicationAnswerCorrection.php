<?php

declare(strict_types=1);

namespace Domain\Admissions;

use DateTimeImmutable;
use DateTimeZone;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;
use Throwable;

use function Codefy\Framework\Helpers\trans;

/**
 * An applicant's private request to correct one submitted answer. Working casework only: approval records the
 * corrected answers through the protected answer history, and this envelope never changes them itself.
 */
final class ApplicationAnswerCorrection
{
    private const array FIELDS = [
        'purpose', 'id', 'application_id', 'person_id', 'owner_user_id', 'field', 'form_id',
        'application_revision', 'status', 'version', 'original', 'proposed', 'reason', 'resolution',
        'created_at', 'resolved_at', 'receipts',
    ];

    private function __construct(#[\SensitiveParameter] private array $data)
    {
    }

    /** A recorded answer value: absent (null), text, a whole number or a confirmation. */
    public static function answer(mixed $value): bool
    {
        return $value === null || is_bool($value) || (is_int($value) && abs($value) <= 999999999)
        || (is_string($value) && mb_check_encoding($value, 'UTF-8') && mb_strlen($value) <= 4000);
    }

    public static function reason(#[\SensitiveParameter] mixed $reason): string
    {
        if (
            !is_string($reason) || !mb_check_encoding($reason, 'UTF-8') || mb_strlen(trim($reason)) < 1
            || mb_strlen(trim($reason)) > 1000 || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $reason)
        ) {
            throw new ValidationException([[
                'field' => 'reason',
                'message' => trans('Enter a reason of 1–1,000 characters.'),
            ]]);
        }
        return trim($reason);
    }

    public static function create(
        EntityId $id,
        EntityId $application,
        EntityId $person,
        EntityId $owner,
        string $field,
        EntityId $form,
        #[\SensitiveParameter] mixed $original,
        #[\SensitiveParameter] mixed $proposed,
        #[\SensitiveParameter] string $reason,
        int $applicationRevision,
        string $at,
    ): self {
        if (
            preg_match('/^[a-z][a-z0-9_]{0,39}$/D', $field) !== 1 || $applicationRevision < 0
            || !self::answer($original) || !self::answer($proposed) || $original === $proposed
        ) {
            throw new ValidationException([[
                'field' => 'value',
                'message' => trans('Enter a different answer for this question.'),
            ]]);
        }
        $record = new self([
            'purpose' => 'admissions.answer_correction',
            'id' => $id->value,
            'application_id' => $application->value,
            'person_id' => $person->value,
            'owner_user_id' => $owner->value,
            'field' => $field,
            'form_id' => $form->value,
            'application_revision' => $applicationRevision,
            'status' => 'requested',
            'version' => 0,
            'original' => $original,
            'proposed' => $proposed,
            'reason' => self::reason($reason),
            'resolution' => null,
            'created_at' => $at,
            'resolved_at' => null,
            'receipts' => [],
        ]);
        $record->remember('request', $owner, $record->intent('request', 0, $applicationRevision, $proposed, $reason));
        return $record;
    }

    public function intent(
        string $action,
        int $version,
        int $applicationRevision,
        #[\SensitiveParameter] mixed $value,
        #[\SensitiveParameter] string $reason,
    ): string {
        return hash('sha256', json_encode([
            $this->data['id'], $this->data['application_id'], $this->data['owner_user_id'], $this->data['field'],
            $action, $version, $applicationRevision, $value, trim($reason),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    /** The accepted result of the same actor's identical action, or null when it has not been accepted. */
    public function retry(string $action, EntityId $actor, string $intent): ?array
    {
        $receipt = $this->data['receipts'][$action] ?? null;
        if ($receipt === null) {
            return null;
        }
        if ($receipt['actor_id'] !== $actor->value || !hash_equals($receipt['intent'], $intent)) {
            throw new ConcurrentModificationException(
                trans('This answer correction was already handled differently. Refresh the requests.'),
            );
        }
        return $this->confirmation($action);
    }

    /**
     * Approves, declines or cancels the open request.
     *
     * @return array<string,mixed>
     */
    public function resolve(
        string $action,
        EntityId $actor,
        int $version,
        int $applicationRevision,
        #[\SensitiveParameter] mixed $value,
        #[\SensitiveParameter] string $reason,
        string $at,
        ?string $revisionId = null,
    ): array {
        if (
            !in_array($action, ['approve', 'decline', 'cancel'], true) || $applicationRevision < 0
            || ($action === 'cancel' && $actor->value !== $this->data['owner_user_id'])
            || (($action === 'approve') !== ($revisionId !== null)) || !self::answer($value)
        ) {
            throw new CorruptHistoryException();
        }
        $intent = $this->intent($action, $version, $applicationRevision, $value, $reason);
        if (($accepted = $this->retry($action, $actor, $intent)) !== null) {
            return $accepted;
        }
        if ($this->data['status'] !== 'requested' || $version !== $this->data['version'] || $version !== 0) {
            throw new ConcurrentModificationException(trans('Refresh the answer correction requests.'));
        }
        $this->data['status'] = ['approve' => 'approved', 'decline' => 'declined', 'cancel' => 'cancelled'][$action];
        $this->data['version'] = 1;
        $this->data['resolution'] = [
            'value' => $action === 'approve' ? $value : null,
            'reason' => self::reason($reason),
            'by' => $actor->value,
            'revision_id' => $revisionId,
        ];
        $this->data['resolved_at'] = $at;
        return $this->remember($action, $actor, $intent);
    }

    private function remember(string $action, EntityId $actor, string $intent): array
    {
        $this->data['receipts'][$action] = [
            'actor_id' => $actor->value,
            'intent' => $intent,
            'result' => array_intersect_key($this->data, array_flip(['id', 'status', 'version'])),
        ];
        return $this->confirmation($action);
    }

    private function confirmation(string $action): array
    {
        return $this->data['receipts'][$action]['result'] + [
            'application_id' => $this->data['application_id'],
            'field' => $this->data['field'],
        ];
    }

    /** @return array<string,mixed> */
    public function facts(): array
    {
        return $this->data;
    }

    /**
     * The request as its owner or admissions staff see it. The approving actor stays internal.
     *
     * @return array<string,mixed>
     */
    public function view(int $applicationRevision, bool $ownerChanged): array
    {
        $resolution = $this->data['resolution'];
        return array_intersect_key($this->data, array_flip([
            'id', 'field', 'status', 'version', 'original', 'proposed', 'reason', 'created_at', 'resolved_at',
        ])) + [
            'final_value' => $resolution['value'] ?? null,
            'reply' => $resolution['reason'] ?? null,
            'application_changed' => $applicationRevision !== $this->data['application_revision'],
            'owner_changed' => $ownerChanged,
        ];
    }

    public static function restore(#[\SensitiveParameter] array $data): self
    {
        try {
            if (
                count($data) !== count(self::FIELDS) || array_diff(self::FIELDS, array_keys($data)) !== []
                || $data['purpose'] !== 'admissions.answer_correction'
                || !in_array($data['status'], ['requested', 'approved', 'declined', 'cancelled'], true)
                || $data['version'] !== ($data['status'] === 'requested' ? 0 : 1)
                || !is_int($data['application_revision']) || $data['application_revision'] < 0
                || !is_array($data['receipts']) || !isset($data['receipts']['request'])
                || count($data['receipts']) !== ($data['status'] === 'requested' ? 1 : 2)
                || !self::answer($data['original']) || !self::answer($data['proposed'])
                || $data['original'] === $data['proposed']
                || preg_match('/^[a-z][a-z0-9_]{0,39}$/D', (string) $data['field']) !== 1
            ) {
                throw new CorruptHistoryException();
            }
            foreach (['id', 'application_id', 'person_id', 'owner_user_id', 'form_id'] as $key) {
                new EntityId($data[$key]);
            }
            foreach (['created_at', 'resolved_at'] as $key) {
                if ($key === 'resolved_at' && $data[$key] === null && $data['status'] === 'requested') {
                    continue;
                }
                $date = is_string($data[$key])
                ? DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $data[$key], new DateTimeZone('UTC'))
                : false;
                if ($date === false || $date->format('Y-m-d\TH:i:s\Z') !== $data[$key]) {
                    throw new CorruptHistoryException();
                }
            }
            self::reason($data['reason']);
            foreach ($data['receipts'] as $action => $receipt) {
                if (
                    !in_array($action, ['request', 'approve', 'decline', 'cancel'], true) || !is_array($receipt)
                    || count($receipt) !== 3 || !is_string($receipt['intent'] ?? null)
                    || !is_array($receipt['result'] ?? null)
                ) {
                    throw new CorruptHistoryException();
                }
                new EntityId($receipt['actor_id']);
            }
            $resolution = $data['resolution'];
            if ($data['status'] === 'requested') {
                if ($resolution !== null) {
                    throw new CorruptHistoryException();
                }
            } else {
                $action = ['approved' => 'approve', 'declined' => 'decline', 'cancelled' => 'cancel'][$data['status']];
                if (
                    !is_array($resolution) || count($resolution) !== 4
                    || array_diff(['value', 'reason', 'by', 'revision_id'], array_keys($resolution)) !== []
                    || !isset($data['receipts'][$action])
                    || !self::answer($resolution['value'] ?? null)
                    || ($action !== 'approve' && $resolution['value'] !== null)
                    || (($action === 'approve') !== is_string($resolution['revision_id'] ?? null))
                    || $resolution['by'] !== $data['receipts'][$action]['actor_id']
                ) {
                    throw new CorruptHistoryException();
                }
                self::reason($resolution['reason']);
            }
            return new self($data);
        } catch (Throwable) {
            throw new CorruptHistoryException();
        }
    }

    public function __debugInfo(): array
    {
        return ['application_answer_correction' => '[private working request]'];
    }
}
