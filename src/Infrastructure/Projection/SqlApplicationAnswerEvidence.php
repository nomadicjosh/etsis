<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\Repository\SqlApplicationRevisionRepository;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlApplicationAnswerEvidence
{
    public const string REVISIONS = 'sis_application_revisions';
    public const string SUBMISSIONS = 'sis_form_submissions';
    public const string REVISION_COPIES = 'sis_application_revision_copies';
    public const string SUBMISSION_COPIES = 'sis_form_submission_copies';

    public function __construct(
        private SqlRecords $sql,
        private SqlProjectionRecoveryEvidence $evidence,
        private SqlApplicationRevisionRepository $revisions,
    ) {
    }

    public function revision(EntityId $revision, array &$plan, bool $fromLive = false): array
    {
        $id = $revision->value;
        if (isset($plan[self::REVISIONS][$id])) {
            throw new CorruptHistoryException();
        }
        $before = $this->evidence->row(self::REVISIONS, $id);
        $copy = $this->evidence->row(self::REVISION_COPIES, $id);
        $source = ($fromLive ? $before : ($copy ?? $before)) ?? throw new CorruptHistoryException();
        $record = $this->revisions->retainedSubmission($source);
        $wanted = array_intersect_key($record, array_flip([
            'id', 'application_id', 'owner_user_id', 'status', 'version',
        ])) + ['sealed_data' => $source['sealed_data']];
        if ($before !== null && $before['application_id'] !== $wanted['application_id']) {
            throw new CorruptHistoryException();
        }
        if ($fromLive && array_diff_assoc($wanted, $before ?? []) !== []) {
            throw new CorruptHistoryException();
        }
        $plan[self::REVISIONS][$id] = ['before' => $before, 'wanted' => $wanted, 'copy' => $copy];
        return $record;
    }

    public function submission(
        #[\SensitiveParameter] array $birth,
        EntityId $actor,
        array &$plan,
        bool $fromLive = false,
    ): ?array {
        $reference = $birth['source']['submission'];
        if ($reference === null) {
            return null;
        }
        $id = $reference['id'];
        $application = $birth['application']['id'];
        $before = $this->evidence->row(self::SUBMISSIONS, $id);
        $copy = $this->evidence->row(self::SUBMISSION_COPIES, $id);
        $this->assertSubmissionClaim($application, $id);
        if ($before !== null && $before['application_id'] !== $application) {
            throw new CorruptHistoryException();
        }
        $live = $before['encrypted_answers'] ?? null;
        $sealed = ($fromLive ? $live : ($copy['sealed_data'] ?? $live)) ?? throw new CorruptHistoryException();
        $wanted = [
            'id' => $id,
            'form_id' => $reference['form_id'],
            'application_id' => $application,
            'owner_user_id' => $actor->value,
            'encrypted_answers' => $sealed,
            'fingerprint' => $reference['fingerprint'],
        ];
        if ($fromLive && array_diff_assoc($wanted, $before ?? []) !== []) {
            throw new CorruptHistoryException();
        }
        $plan[self::SUBMISSIONS][$id] = ['before' => $before, 'wanted' => $wanted, 'copy' => $copy];
        return $wanted;
    }

    public function selectVerified(\Closure $candidate, \Closure $verify, array &$plan): ?array
    {
        $selected = [];
        try {
            $record = $candidate($selected, true);
            if ($record !== null) {
                $verify($record);
            }
        } catch (CorruptHistoryException) {
            $selected = [];
            $record = $candidate($selected, false);
            if ($record !== null) {
                $verify($record);
            }
        }
        foreach ($selected as $table => $items) {
            foreach ($items as $id => $item) {
                if (isset($plan[$table][$id])) {
                    throw new CorruptHistoryException();
                }
                $plan[$table][$id] = $item;
            }
        }
        return $record;
    }

    public function assertSubmissionClaim(string $application, string $submission): void
    {
        $claims = $this->sql->rows(self::SUBMISSIONS, ['application_id' => $application], 2);
        if ($claims !== [] && array_column($claims, 'id') !== [$submission]) {
            throw new CorruptHistoryException();
        }
    }
}
