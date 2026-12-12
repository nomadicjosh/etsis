<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Communications\Service\MessageCipher;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\StoredEvent;
use Domain\Student\Service\StudentCatalogService;

final readonly class SqlCohortChangeReceiptRecovery
{
    public function __construct(private SqlProjectionRecoveryEvidence $evidence, private MessageCipher $cipher)
    {
    }

    public function plan(
        array $identity,
        StoredEvent $change,
        int $reviewedPosition,
        int $publicationVersion,
        bool $apply,
    ): array {
        $payload = $change->event->payload();
        $context = $change->context;
        $id = $payload['decision_id'];
        if (
            $context->origin !== 'command' || $change->operation?->value !== $id ||
            $context->correlation?->value !== $id || $context->causation?->value !== $payload['previous_decision_id']
        ) {
            throw new CorruptHistoryException();
        }
        $before = $this->evidence->row('sis_student_catalog_changes', $id);
        $wanted = [
            'id' => $id,
            'assignment_id' => $identity['id'],
            'actor_id' => $context->actor?->value ?? throw new CorruptHistoryException(),
            'previous_catalog_id' => $payload['previous_catalog']['catalog_id'] ?? null,
            'catalog_id' => $payload['catalog']['catalog_id'],
            'created_at' => $context->effectiveAt?->format(DATE_ATOM) ?? throw new CorruptHistoryException(),
        ];
        if ($before !== null && $before['assignment_id'] !== $identity['id']) {
            throw new CorruptHistoryException();
        }
        $reason = $context->reason ?? throw new CorruptHistoryException();
        $details = [
            'version' => $payload['previous_binding_version'],
            'note' => $reason,
            'review_revision' => StudentCatalogService::revision([
                'student_id' => $identity['student_id'],
                'assignment_id' => $identity['id'],
                'status' => 'active',
                'entry_term_id' => $identity['entry_term_id'],
                'stream_version' => $reviewedPosition,
                'binding_version' => $payload['previous_binding_version'],
                'before' => $payload['previous_catalog'],
                'after' => $payload['catalog'],
                'publication_version' => $publicationVersion,
                'earlier_history_unknown' => $payload['earlier_history_unknown'],
                'reason' => $reason,
            ]),
        ];
        $sealed = $before['encrypted_note'] ?? null;
        $stored = null;
        if (is_string($sealed)) {
            try {
                $stored = json_decode($this->cipher->open($sealed), true, 16, JSON_THROW_ON_ERROR);
            } catch (\Defuse\Crypto\Exception\WrongKeyOrModifiedCiphertextException | \JsonException) {
                // The protected journal supplies the replacement.
            }
        }
        if ($stored === $details && $before !== null && array_intersect_key($before, $wanted) == $wanted) {
            return [$before, null];
        }
        $wanted['encrypted_note'] = $apply ? $this->cipher->seal(json_encode($details, JSON_THROW_ON_ERROR)) : null;
        return [$before, $wanted];
    }
}
