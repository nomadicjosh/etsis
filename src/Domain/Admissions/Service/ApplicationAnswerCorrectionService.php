<?php

declare(strict_types=1);

namespace Domain\Admissions\Service;

use DateTimeZone;
use Domain\Access\Repository\AccessRepository;
use Domain\Admissions\AdmissionApplication;
use Domain\Admissions\ApplicationAnswerCorrection;
use Domain\Admissions\ApplicationForm;
use Domain\Admissions\Enum\ApplicationStatus;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Admissions\Repository\AdmissionUpdatesRepository;
use Domain\Admissions\Repository\ApplicationAnswerCorrectionRepository;
use Domain\Admissions\Repository\ApplicationDecisionReviewRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/**
 * Applicant requests to correct one submitted answer. Applicants ask; admissions staff with the amendment duty
 * approve (recording a staff answer revision with the original kept in history) or decline with a reason. An
 * approval after a recorded decision never changes that decision: it opens (or adds to) one office review flag,
 * which staff with the decision-correction duty keep with a reason or answer by recording a later decision.
 */
final readonly class ApplicationAnswerCorrectionService
{
    private const int LIMIT = 100;

    public function __construct(
        private ApplicationAnswerCorrectionRepository $corrections,
        private AdmissionsRepository $admissions,
        private AdmissionDecisionLedger $ledger,
        private ApplicationRevisionService $answers,
        private StudentAccess $access,
        private AccessRepository $roles,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private AdmissionUpdatesRepository $updates,
        private ApplicationDecisionReviewRepository $reviews,
    ) {
    }

    /** @return array<string,mixed> */
    public function listing(
        EntityId $application,
        bool $mine,
        bool $finished = false,
        ?EntityId $after = null,
    ): array {
        return $this->run($application, $mine, function (
            AdmissionApplication $a,
            EntityId $actor,
        ) use (
            $mine,
            $finished,
            $after
): array {
            $basis = $this->answers->correctionBasis($a, $mine);
            $owner = $this->admissions->person($a->personId)->ownerUserId;
            $rows = $this->corrections->page($a->id, $mine ? $actor : null, $finished, $after);
            foreach ($rows as $record) {
                $this->belongs($record, $a, $actor, $mine);
            }
            $items = array_slice($rows, 0, 10);
            $open = $this->corrections->openFields($a->id);
            $blocked = $basis['blocked'] ?? ($this->corrections->count($a->id) >= self::LIMIT ? 'limit' : null);
            if (!$mine) {
                $this->audit->record($actor, 'admissions.answer_corrections_read', $a->id);
            }
            return [
                'application_id' => $a->id->value,
                'application_revision' => $a->version,
                'application_status' => $a->status->value,
                'channel' => $mine ? 'owner' : 'staff',
                'finished' => $finished,
                'questions' => $basis['form'] === null ? [] : $this->questions($basis['form'], $basis['answers']),
                'answers' => $basis['answers'],
                'open_fields' => $open,
                'can_request' => $mine && $blocked === null,
                'can_decide' => !$mine && $basis['blocked'] === null && $this->mayApprove(),
                // Office review flags are staff casework; applicants never see them.
                'decision_review' => $mine ? null : $this->reviewView($this->reviews->open($a->id), $a),
                'can_keep_decision' => !$mine && $this->may('sis:admissions:correct'),
                'unavailable' => $blocked,
                'items' => array_map(
                    static fn(ApplicationAnswerCorrection $r): array => $r->view(
                        $a->version,
                        $r->facts()['owner_user_id'] !== $owner?->value,
                    ),
                    $items,
                ),
                'next_after' => count($rows) > 10 ? end($items)->facts()['id'] : null,
                'new_id' => EntityId::generate()->value,
            ];
        });
    }

    /** @return array<string,mixed> */
    public function request(
        EntityId $application,
        EntityId $id,
        string $field,
        #[\SensitiveParameter] mixed $value,
        #[\SensitiveParameter] string $reason,
        int $revision,
    ): array {
        return $this->run($application, true, function (
            AdmissionApplication $a,
            EntityId $actor,
        ) use (
            $id,
            $field,
            $value,
            $reason,
            $revision
): array {
            $value = $this->normalized($value);
            $old = $this->corrections->find($a->id, $id);
            if ($old !== null) {
                $this->belongs($old, $a, $actor, true);
                if ($old->facts()['field'] !== $field) {
                    throw new ConcurrentModificationException(trans('This request reference was already used.'));
                }
                return $old->retry('request', $actor, $old->intent('request', 0, $revision, $value, $reason))
                    ?? throw new CorruptHistoryException();
            }
            $basis = $this->answers->correctionBasis($a, true);
            if ($basis['blocked'] !== null || $basis['form'] === null || $revision !== $a->version) {
                throw new ConcurrentModificationException(
                    trans('Refresh your application answers to check whether corrections are available.'),
                );
            }
            if (in_array($field, $this->corrections->openFields($a->id), true)) {
                $this->invalid('field', trans('You already have an open correction request for this question.'));
            }
            if ($this->corrections->count($a->id) >= self::LIMIT) {
                $this->invalid('field', trans('Contact the admissions office about further answer corrections.'));
            }
            $original = $basis['answers'][$field] ?? null;
            $this->changed($basis['form'], $basis['answers'], $field, $value);
            $record = ApplicationAnswerCorrection::create(
                $id,
                $a->id,
                $a->personId,
                $actor,
                $field,
                $basis['form']->id,
                $original,
                $value,
                $reason,
                $revision,
                $this->now(),
            );
            $this->corrections->save($record, null);
            $this->audit->record($actor, 'admissions.answer_correction_requested', $id);
            return $record->retry('request', $actor, $record->intent('request', 0, $revision, $value, $reason))
                ?? throw new CorruptHistoryException();
        });
    }

    /**
     * Cancels (applicant), approves or declines (staff) an open request.
     *
     * @return array<string,mixed>
     */
    public function resolve(
        EntityId $application,
        EntityId $id,
        string $action,
        int $version,
        int $revision,
        #[\SensitiveParameter] string $reason,
        #[\SensitiveParameter] mixed $value = null,
        ?EntityId $operation = null,
    ): array {
        if (!in_array($action, ['cancel', 'approve', 'decline'], true)) {
            throw new AccessDeniedException();
        }
        $mine = $action === 'cancel';
        if (($action === 'approve') !== ($operation !== null)) {
            throw new AccessDeniedException();
        }
        return $this->run($application, $mine, function (
            AdmissionApplication $a,
            EntityId $actor,
        ) use (
            $id,
            $action,
            $mine,
            $version,
            $revision,
            $reason,
            $value,
            $operation
): array {
            $value = $action === 'approve' ? $this->normalized($value) : null;
            $record = $this->corrections->find($a->id, $id)
                ?? throw new RecordNotFoundException(trans('Answer correction request not found.'));
            $this->belongs($record, $a, $actor, $mine);
            $intent = $record->intent($action, $version, $revision, $value, $reason);
            if (($accepted = $record->retry($action, $actor, $intent)) !== null) {
                return $accepted;
            }
            if ($revision !== $a->version) {
                throw new ConcurrentModificationException(trans('Refresh the answer correction requests.'));
            }
            $revisionId = null;
            if ($action === 'approve') {
                $this->access->requirePermission('sis:admissions:amend');
                $facts = $record->facts();
                $basis = $this->answers->correctionBasis($a, false);
                if ($basis['blocked'] !== null || $basis['form'] === null) {
                    $this->invalid('value', trans('This application is not open for answer corrections.'));
                }
                if ($basis['form']->id->value !== $facts['form_id']) {
                    throw new CorruptHistoryException();
                }
                $answers = $this->changed($basis['form'], $basis['answers'], $facts['field'], $value);
                $result = $this->answers->recordCorrection(
                    $a,
                    $answers,
                    ApplicationAnswerCorrection::reason($reason),
                    $operation,
                    $actor,
                    [
                        'id' => $facts['id'],
                        'instructions' => $facts['reason'],
                        'by' => $facts['owner_user_id'],
                        'at' => $facts['created_at'],
                    ],
                );
                $revisionId = $result['revision_id'];
                if ($a->status !== ApplicationStatus::Submitted) {
                    $this->flag($a, $basis, $facts, $answers[$facts['field']] ?? null, $actor);
                }
            }
            $accepted = $record->resolve(
                $action,
                $actor,
                $version,
                $revision,
                $value,
                $reason,
                $this->now(),
                $revisionId,
            );
            $this->corrections->save($record, $version);
            $owner = $this->admissions->person($a->personId)->ownerUserId;
            if (!$mine && $record->facts()['owner_user_id'] === $owner?->value) {
                $this->updates->record(
                    $a->id,
                    $owner,
                    $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z'),
                );
            }
            $this->audit->record($actor, 'admissions.answer_correction_' . $action, $id);
            return $accepted;
        });
    }

    /**
     * Keeps the recorded decision after answers were corrected following it. A later recorded decision closes the
     * flag instead; this records only the office's reasoned choice to leave the decision as it is.
     *
     * @return array<string,mixed>
     */
    public function keepDecision(
        EntityId $application,
        EntityId $id,
        int $version,
        #[\SensitiveParameter] string $reason,
    ): array {
        return $this->run($application, false, function (
            AdmissionApplication $a,
            EntityId $actor,
        ) use (
            $id,
            $version,
            $reason
): array {
            $this->access->requirePermission('sis:admissions:correct');
            $reason = trim($reason);
            if ($reason === '' || mb_strlen($reason) > 2000) {
                $this->invalid('reason', trans('Give a reason for keeping the decision.'));
            }
            $review = $this->reviews->find($a->id, $id)
                ?? throw new RecordNotFoundException(trans('Decision review not found.'));
            if ($review['person_id'] !== $a->personId->value) {
                throw new AccessDeniedException();
            }
            $kept = $review['resolution'] ?? null;
            if (
                $review['status'] === 'kept' && $review['version'] === $version + 1
                && ($kept['by'] ?? null) === $actor->value && hash_equals((string) ($kept['reason'] ?? ''), $reason)
            ) {
                return $this->keptResult($a, $review);
            }
            if ($review['status'] !== 'open' || $review['version'] !== $version) {
                throw new ConcurrentModificationException(trans('Refresh the decision review.'));
            }
            if ($this->ledger->current($a)['decision_id'] !== $review['decision_id']) {
                throw new ConcurrentModificationException(trans('Refresh the decision review.'));
            }
            $review['status'] = 'kept';
            $review['version'] = $version + 1;
            $review['resolved_at'] = $this->now();
            $review['resolution'] = ['action' => 'keep', 'by' => $actor->value, 'at' => $review['resolved_at'],
                'reason' => $reason];
            $this->reviews->save($review, $version);
            $this->audit->record($actor, 'admissions.decision_review_kept', $id);
            return $this->keptResult($a, $review);
        });
    }

    /**
     * Opens the application's decision review flag, or adds this correction to the open one. The answer at the
     * decision is the answer before the first correction of that question since this decision was recorded.
     *
     * @param array{form: ?ApplicationForm, answers: array<string,mixed>, blocked: ?string} $basis
     * @param array<string,mixed> $facts
     */
    private function flag(
        AdmissionApplication $a,
        #[\SensitiveParameter] array $basis,
        #[\SensitiveParameter] array $facts,
        #[\SensitiveParameter] mixed $corrected,
        EntityId $actor,
    ): void {
        $decision = $this->ledger->current($a);
        $decisionId = (string) ($decision['decision_id'] ?? throw new CorruptHistoryException());
        $field = $facts['field'];
        $atDecision = $basis['answers'][$field] ?? null;
        foreach ($this->reviews->forDecision($a->id, $decisionId) as $earlier) {
            foreach ($earlier['items'] as $item) {
                if ($item['field'] === $field) {
                    $atDecision = $item['at_decision'];
                    break 2;
                }
            }
        }
        $label = $field;
        foreach ($basis['form']?->fields ?? [] as $question) {
            if ($question['key'] === $field) {
                $label = (string) $question['label'];
            }
        }
        $now = $this->now();
        $open = $this->reviews->open($a->id);
        if ($open !== null && $open['decision_id'] !== $decisionId) {
            throw new CorruptHistoryException();
        }
        $review = $open ?? [
            'id' => EntityId::generate()->value,
            'application_id' => $a->id->value,
            'person_id' => $a->personId->value,
            'decision_id' => $decisionId,
            'opened_at' => $now,
            'decision_status' => $a->status->value,
            'decision_at' => $decision['effective_at'] ?? null,
            'items' => [],
            'resolution' => null,
            'status' => 'open',
            'version' => 0,
            'resolved_at' => null,
        ];
        if (count($review['items']) >= 100) {
            throw new ConcurrentModificationException(
                trans('Contact the admissions office about further answer corrections.'),
            );
        }
        $review['items'][] = ['correction_id' => $facts['id'], 'field' => $field, 'label' => $label,
            'at_decision' => $atDecision, 'corrected' => $corrected, 'corrected_at' => $now,
            'corrected_by' => $actor->value];
        $expected = $open === null ? null : $review['version'];
        $review['version'] = $open === null ? 0 : $review['version'] + 1;
        $this->reviews->save($review, $expected);
        $this->audit->record($actor, 'admissions.decision_review_flagged', new EntityId($review['id']));
    }

    /** @return array<string,mixed>|null */
    private function reviewView(#[\SensitiveParameter] ?array $review, AdmissionApplication $a): ?array
    {
        if ($review === null) {
            return null;
        }
        if ($review['person_id'] !== $a->personId->value) {
            throw new AccessDeniedException();
        }
        return [
            'id' => $review['id'],
            'version' => $review['version'],
            'decision_status' => $review['decision_status'],
            'decision_at' => $review['decision_at'],
            'opened_at' => $review['opened_at'],
            'items' => array_map(static fn(array $item): array => [
                'field' => $item['field'],
                'label' => $item['label'],
                'at_decision' => $item['at_decision'],
                'corrected' => $item['corrected'],
                'corrected_at' => $item['corrected_at'],
            ], $review['items']),
        ];
    }

    /** @return array<string,mixed> */
    private function keptResult(AdmissionApplication $a, array $review): array
    {
        return ['application_id' => $a->id->value, 'id' => $review['id'], 'status' => $review['status'],
            'version' => $review['version'], 'resolved_at' => $review['resolved_at']];
    }

    /**
     * The accepted result of this actor's own identical action. Records nothing.
     *
     * @return array<string,mixed>
     */
    public function outcome(
        EntityId $application,
        EntityId $id,
        string $action,
        int $version,
        int $revision,
        #[\SensitiveParameter] string $reason,
        #[\SensitiveParameter] mixed $value = null,
    ): array {
        if (!in_array($action, ['request', 'cancel', 'approve', 'decline'], true)) {
            throw new AccessDeniedException();
        }
        $mine = in_array($action, ['request', 'cancel'], true);
        return $this->run($application, $mine, function (
            AdmissionApplication $a,
            EntityId $actor,
        ) use (
            $id,
            $action,
            $mine,
            $version,
            $revision,
            $reason,
            $value
): array {
            $record = $this->corrections->find($a->id, $id)
                ?? throw new RecordNotFoundException(trans('Answer correction request not found.'));
            $this->belongs($record, $a, $actor, $mine);
            $value = in_array($action, ['request', 'approve'], true) ? $this->normalized($value) : null;
            return $record->retry($action, $actor, $record->intent($action, $version, $revision, $value, $reason))
                ?? throw new RecordNotFoundException(trans('Answer correction request not found.'));
        });
    }

    /**
     * The full answer set with one question changed. Refuses an unchanged value, an answer the question's own
     * rules reject, a question the current answers hide, and a change that would alter other answers.
     *
     * @return array<string,mixed>
     */
    private function changed(
        ApplicationForm $form,
        #[\SensitiveParameter] array $answers,
        string $field,
        #[\SensitiveParameter] mixed $value,
    ): array {
        if (!in_array($field, array_column($form->fields, 'key'), true)) {
            $this->invalid('field', trans('Choose a question from your submitted application.'));
        }
        $proposed = $answers;
        if ($value === null) {
            unset($proposed[$field]);
        } else {
            $proposed[$field] = $value;
        }
        if (($answers[$field] ?? null) === $value) {
            $this->invalid('value', trans('Enter a different answer for this question.'));
        }
        try {
            $canonical = $form->validate($proposed);
        } catch (ValidationException $error) {
            throw new ValidationException(array_map(static fn(array $item): array => [
                'field' => 'value',
                'message' => $item['field'] === $field
                    ? $item['message']
                    : trans('This change would need other answers to change too. Ask admissions about it instead.'),
            ], $error->errors));
        } catch (\InvalidArgumentException) {
            $this->invalid('field', trans('Choose a question from your submitted application.'));
        }
        if ($value !== null && !array_key_exists($field, $canonical)) {
            $this->invalid('field', trans('This question does not apply to your current answers.'));
        }
        $others = static function (array $set) use ($field): array {
            unset($set[$field]);
            ksort($set);
            return $set;
        };
        if ($others($canonical) !== $others($answers)) {
            $this->invalid(
                'value',
                trans('This change would need other answers to change too. Ask admissions about it instead.'),
            );
        }
        return $canonical;
    }

    /** @return list<array<string,mixed>> */
    private function questions(ApplicationForm $form, #[\SensitiveParameter] array $answers): array
    {
        $visible = [];
        foreach ($form->fields as $field) {
            if ($field['show_when'] !== null) {
                $types = [];
                foreach ($form->fields as $item) {
                    $types[$item['key']] = match ($item['type']) {
                        'number' => 'integer', 'checkbox' => 'boolean', default => 'string',
                    };
                }
                if (!new \Domain\Rules\RuleSet($field['show_when'], $types)->matches($answers)) {
                    continue;
                }
            }
            $visible[] = array_intersect_key($field, array_flip([
                'key', 'type', 'label', 'help', 'required', 'options', 'settings',
            ])) + ['show_when' => null];
        }
        return $visible;
    }

    private function normalized(#[\SensitiveParameter] mixed $value): mixed
    {
        if ($value === '') {
            return null;
        }
        if (!ApplicationAnswerCorrection::answer($value)) {
            $this->invalid('value', trans('Enter a valid answer for this question.'));
        }
        return $value;
    }

    private function mayApprove(): bool
    {
        return $this->may('sis:admissions:amend');
    }

    private function may(string $permission): bool
    {
        try {
            $this->access->requirePermission($permission);
            return true;
        } catch (AccessDeniedException) {
            return false;
        }
    }

    private function belongs(
        ApplicationAnswerCorrection $record,
        AdmissionApplication $a,
        EntityId $actor,
        bool $mine,
    ): void {
        $f = $record->facts();
        if (
            $f['application_id'] !== $a->id->value || $f['person_id'] !== $a->personId->value
            || ($mine && $f['owner_user_id'] !== $actor->value)
            || (!$mine && $this->roles->isSuper($f['owner_user_id']) && !$this->roles->isSuper($actor->value))
        ) {
            throw new AccessDeniedException();
        }
    }

    private function authorize(EntityId $id, EntityId $actor, bool $mine): AdmissionApplication
    {
        if ($this->access->authenticatedUserId()->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        if (!$mine && $this->access->requirePermission('sis:admissions:manage')->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        $a = $this->admissions->application($id);
        $owner = $this->admissions->person($a->personId)->ownerUserId;
        if (
            ($mine && $owner?->value !== $actor->value)
            || (
                !$mine && $owner !== null && $this->roles->isSuper($owner->value)
                && !$this->roles->isSuper($actor->value)
            )
        ) {
            throw new AccessDeniedException();
        }
        return $a;
    }

    /** @param callable(AdmissionApplication, EntityId): array $work */
    private function run(EntityId $id, bool $mine, callable $work): array
    {
        $actor = $this->access->authenticatedUserId();
        $route = $this->authorize($id, $actor, $mine);
        return $this->transactions->run(function () use ($id, $mine, $actor, $route, $work): array {
            if (!$mine) {
                $this->roles->lock();
            }
            $this->admissions->lockPerson($route->personId);
            $this->admissions->lockApplication($id);
            $a = $this->authorize($id, $actor, $mine);
            if ($a->personId->value !== $route->personId->value) {
                throw new ConcurrentModificationException(trans('Refresh the application before continuing.'));
            }
            $this->ledger->verify($a);
            $result = $work($a, $actor);
            $this->authorize($id, $actor, $mine);
            return $result;
        });
    }

    private function invalid(string $field, string $message): never
    {
        throw new ValidationException([['field' => $field, 'message' => $message]]);
    }

    private function now(): string
    {
        return $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }
}
