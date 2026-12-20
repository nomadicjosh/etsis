<?php

declare(strict_types=1);

namespace Domain\Finance\Service;

use DateTimeZone;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Communications\Service\MessageCipher;
use Domain\Finance\FinancialReview;
use Domain\Finance\Repository\AccountRepository;
use Domain\Finance\Repository\FinancialReviewRepository;
use Domain\Finance\ValueObject\PostingReference;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Repository\HiatusRepository;
use Domain\Student\StudentHiatus;

use function Codefy\Framework\Helpers\trans;

final readonly class FinancialReviewService
{
    public function __construct(
        private FinancialReviewRepository $reviews,
        private HiatusRepository $hiatuses,
        private AdmissionsRepository $admissions,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private MessageCipher $cipher,
        private Clock $clock,
        private AccountRepository $accounts,
    ) {
    }

    /** @return array<string, mixed> */
    public function request(EntityId $student, EntityId $hiatus): array
    {
        $actor = $this->access->requirePermission("sis:registration:manage");
        return $this->transactions->run(function () use ($student, $hiatus, $actor): array {
            $this->hiatuses->lockStudent($student);
            $this->hiatuses->lock($hiatus);
            $source = $this->source($student, $hiatus);
            $existing = $this->reviews->forHiatus($hiatus);
            if ($existing !== null) {
                $this->authorize("sis:registration:manage", $actor);
                return $this->metadata($existing);
            }
            if ($source->voided) {
                throw new ValidationException([
                    ["field" => "hiatus", "message" => "A voided academic case cannot start a new hand-off."],
                ]);
            }
            $review = new FinancialReview(EntityId::generate(), $student, $hiatus, $actor, $this->now());
            $this->reviews->add($review);
            $this->audit->record($actor, "finance.review_requested", $review->id);
            $this->authorize("sis:registration:manage", $actor);
            if ($this->reviews->forHiatus($hiatus) != $review || $this->source($student, $hiatus) != $source) {
                throw new ConcurrentModificationException(trans('The finance review changed. Reload it.'));
            }
            return $this->metadata($review);
        });
    }

    /** Registrar visibility deliberately excludes finance notes, account data and assignee identity.
     * @return array<string, mixed>|null
     */
    public function progress(EntityId $student, EntityId $hiatus): ?array
    {
        $actor = $this->authorize("sis:registration:manage");
        $this->source($student, $hiatus);
        $review = $this->reviews->forHiatus($hiatus);
        $this->authorize("sis:registration:manage", $actor);
        return $review === null ? null : $this->metadata($review);
    }

    /** @return array<string, mixed> */
    public function page(?string $status, ?EntityId $after = null): array
    {
        $actor = $this->staff();
        if ($status !== null && !in_array($status, ["open", "in_review", "completed", "cancelled"], true)) {
            throw new ValidationException([["field" => "status", "message" => "Choose a valid review status."]]);
        }
        $rows = $this->reviews->page($status, $after);
        $more = count($rows) > 50;
        $rows = array_slice($rows, 0, 50);
        $this->staff($actor);
        return [
            "status" => $status,
            "after" => $after?->value,
            "items" => array_map(
                static fn(array $r): array => [
                    "id" => $r["id"],
                    "student_id" => $r["student_id"],
                    "status" => $r["status"],
                    "given_name" => $r["given_name"],
                    "family_name" => $r["family_name"],
                    "institutional_id" => $r["institutional_id"],
                    "created_at" => $r["created_at"],
                ],
                $rows,
            ),
            "next_after" => $more ? $rows[49]["id"] : null,
        ];
    }

    /** @return array<string, mixed> */
    public function view(EntityId $id): array
    {
        $actor = $this->staff();
        return $this->transactions->run(function () use ($id, $actor): array {
            $review = $this->reviews->get($id);
            $student = $this->admissions->student($review->student);
            $person = $this->admissions->person($student->personId);
            $hiatus = $this->source($student->id, $review->hiatus);
            $this->audit->record($actor, "finance.review_read", $id);
            $readAccounts = $this->canReadAccounts($actor);
            $this->staff($actor, $readAccounts);
            if (
                $this->reviews->get($id) != $review
                || $this->admissions->student($review->student) != $student
                || $this->admissions->person($student->personId) != $person
                || $this->source($student->id, $review->hiatus) != $hiatus
            ) {
                throw new ConcurrentModificationException(trans('The finance review changed. Reload it.'));
            }
            return $this->metadata($review) + [
                "student" => [
                    "id" => $student->id->value,
                    "given_name" => $person->givenName,
                    "family_name" => $person->familyName,
                    "institutional_id" => $person->institutionalId->value,
                ],
                "version" => $review->version,
                "source" => [
                    "id" => $hiatus->id->value,
                    "starts_on" => $hiatus->dates->start->format("Y-m-d"),
                    "ends_on" => $hiatus->dates->end?->format("Y-m-d"),
                    "voided" => $hiatus->voided,
                ],
                "assigned_to_me" => $review->assignedTo?->value === $actor->value,
                "can_view_accounts" => $readAccounts,
            ];
        });
    }

    /**
     * @param list<PostingReference> $postings
     * @return array<string, mixed>
     */
    public function change(
        EntityId $id,
        EntityId $operation,
        int $version,
        string $action,
        #[\SensitiveParameter] string $reason,
        array $postings = [],
    ): array {
        $actor = $this->staff(accounts: $postings !== []);
        $references = $this->references($postings);
        $request = $this->decisionRequest($version, $action, $reason, $references);
        return $this->transactions->run(function () use (
            $id,
            $operation,
            $version,
            $action,
            $actor,
            $request,
            $references,
        ): array {
            $this->reviews->lock($id);
            $current = $this->reviews->get($id);
            $previous = $this->reviews->action($operation);
            if ($previous !== null) {
                return $this->accepted($previous, $id, $actor, $request, $references);
            }
            if ($current->version !== $version) {
                throw new ConcurrentModificationException("The finance review changed. Reload it before saving.");
            }
            $next = $current->change($action, $actor);
            $linked = $this->verifyPostings($current, $references);
            $this->staff($actor, $references !== []);
            $this->reviews->save($next, $version);
            $result = $this->metadata($next);
            $decision = [
                "request" => $request,
                "previous_status" => $current->status,
                "previous_assignee" => $current->assignedTo?->value,
                "result" => $result,
                "postings" => $linked,
            ];
            $this->reviews->record(
                $operation,
                $id,
                $actor,
                $this->cipher->seal(json_encode($decision, JSON_THROW_ON_ERROR)),
                $this->now(),
            );
            $this->audit->record($actor, "finance.review_" . $action, $id);
            $this->staff($actor, $references !== []);
            $stored = $this->reviews->action($operation);
            if (
                ($stored['review_id'] ?? null) !== $id->value
                || ($stored['actor_id'] ?? null) !== $actor->value
                || $this->payload($stored) !== $decision
                || $this->reviews->get($id) != $next
                || $this->verifyPostings($next, $references) !== $linked
            ) {
                throw new ConcurrentModificationException(trans('The finance review changed. Reload it.'));
            }
            return $result;
        });
    }

    /**
     * The result of this staff member's recorded finance change; records nothing.
     *
     * @param list<PostingReference> $postings
     * @return array<string, mixed>
     */
    public function changed(
        EntityId $id,
        EntityId $operation,
        int $version,
        string $action,
        #[\SensitiveParameter] string $reason,
        array $postings = [],
    ): array {
        $actor = $this->staff(accounts: $postings !== []);
        $references = $this->references($postings);
        $request = $this->decisionRequest($version, $action, $reason, $references);
        return $this->transactions->run(function () use ($id, $operation, $actor, $request, $references): array {
            $this->reviews->lock($id);
            $previous = $this->reviews->action($operation)
                ?? throw new RecordNotFoundException(trans('No matching finance review change was found.'));
            return $this->accepted($previous, $id, $actor, $request, $references);
        });
    }

    /**
     * A recorded change replays only for the same review, staff member and request.
     *
     * @param array<string, mixed> $previous
     * @param array<string, mixed> $request
     * @param list<PostingReference> $references
     * @return array<string, mixed>
     */
    private function accepted(
        #[\SensitiveParameter] array $previous,
        EntityId $id,
        EntityId $actor,
        #[\SensitiveParameter] array $request,
        array $references,
    ): array {
        $data = $this->payload($previous);
        if (
            ($data["result"]["id"] ?? null) !== $id->value ||
            $previous["review_id"] !== $id->value ||
            $previous["actor_id"] !== $actor->value ||
            $data["request"] !== $request
        ) {
            throw new ConcurrentModificationException("This operation belongs to another finance change.");
        }
        $this->staff($actor, $references !== []);
        return $data["result"];
    }

    /** @param list<PostingReference> $postings
     * @return array<string, mixed>
     */
    public function receipt(
        EntityId $id,
        EntityId $operation,
        int $version,
        string $action,
        #[\SensitiveParameter] string $reason,
        array $postings = [],
    ): array {
        $actor = $this->staff(accounts: $postings !== []);
        $request = $this->decisionRequest($version, $action, $reason, $this->references($postings));
        return $this->transactions->run(function () use ($id, $operation, $actor, $request): array {
            $row = $this->reviews->action($operation);
            if (($row['review_id'] ?? null) !== $id->value || ($row['actor_id'] ?? null) !== $actor->value) {
                throw new RecordNotFoundException(trans('No matching finance review change was found.'));
            }
            $data = $this->payload($row);
            if (($data['result']['id'] ?? null) !== $id->value || ($data['request'] ?? null) !== $request) {
                throw new ConcurrentModificationException(trans('The saved finance change differs from this request.'));
            }
            $this->audit->record($actor, 'finance.review_receipt_read', $operation);
            $this->staff($actor, isset($request['postings']));
            if ($this->reviews->action($operation) !== $row) {
                throw new ConcurrentModificationException(trans('The saved finance change differs from this request.'));
            }
            return $data['result'];
        });
    }

    /** @param list<PostingReference> $references
     * @return array<string, mixed>
     */
    private function decisionRequest(
        int $version,
        string $action,
        #[\SensitiveParameter] string $reason,
        array $references,
    ): array {
        if ($references !== [] && $action !== "complete") {
            throw new ValidationException([
                ["field" => "postings", "message" => "Posting references belong to a completed review outcome."],
            ]);
        }
        $note = trim($reason);
        if (
            !mb_check_encoding($note, "UTF-8") ||
            $note === "" ||
            mb_strlen($note) > 10000 ||
            preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $note)
        ) {
            throw new ValidationException([
                ["field" => "note", "message" => "Enter a finance note of up to 10,000 characters."],
            ]);
        }
        $request = ["version" => $version, "action" => $action, "note" => $note];
        if ($references !== []) {
            $request["postings"] = array_map(static fn(PostingReference $p): array => $p->values(), $references);
        }
        return $request;
    }

    /** @return array<string, mixed> */
    public function history(EntityId $id, ?EntityId $after = null): array
    {
        $actor = $this->staff();
        return $this->transactions->run(function () use ($id, $after, $actor): array {
            $readAccounts = $this->canReadAccounts($actor);
            $review = $this->reviews->get($id);
            $this->audit->record($actor, "finance.review_history_read", $id);
            $this->staff($actor, $readAccounts);
            if ($this->reviews->get($id) != $review) {
                throw new ConcurrentModificationException(trans('The finance review changed. Reload it.'));
            }
            $rows = $this->reviews->history($id, $after);
            $items = [];
            foreach ($rows as $index => $row) {
                $data = $this->payload($row);
                if (($data['result']['id'] ?? null) !== $id->value) {
                    throw new ConcurrentModificationException(trans('The finance review changed. Reload it.'));
                }
                if ($index === 50) {
                    break;
                }
                $items[] = [
                    "id" => $row["id"],
                    "created_at" => $row["created_at"],
                    "action" => $data["request"]["action"],
                    "note" => $data["request"]["note"],
                    "actor_name" => \Domain\Shared\ValueObject\ActorName::short(
                        $row["given_name"],
                        $row["family_name"],
                    ) ?? "",
                    "previous_status" => $data["previous_status"],
                    "status" => $data["result"]["status"],
                    "postings" => $readAccounts ? $data["postings"] ?? [] : [],
                ];
            }
            $this->staff($actor, $readAccounts);
            return [
                "review_id" => $review->id->value,
                "student_id" => $review->student->value,
                "after" => $after?->value,
                "items" => $items,
                "next_after" => count($rows) > 50 ? $rows[49]["id"] : null,
            ];
        });
    }

    /** Labels only; statements still use their existing authorized, bounded selected-account read.
     * @return array<string,mixed>
     */
    public function accounts(EntityId $id, ?EntityId $after = null): array
    {
        $actor = $this->staff(accounts: true);
        return $this->transactions->run(function () use ($id, $after, $actor): array {
            $review = $this->reviews->get($id);
            $this->audit->record($actor, "finance.review_accounts_read", $id);
            $this->staff($actor, true);
            if ($this->reviews->get($id) != $review) {
                throw new ConcurrentModificationException(trans('The finance review changed. Reload it.'));
            }
            $rows = $this->reviews->accounts($review->student, $after);
            $more = count($rows) > 25;
            $rows = array_slice($rows, 0, 25);
            $this->staff($actor, true);
            return [
                "review_id" => $review->id->value,
                "student_id" => $review->student->value,
                "after" => $after?->value,
                "items" => $rows,
                "next_after" => $more ? $rows[24]["id"] : null,
            ];
        });
    }

    /** @param list<PostingReference> $postings
     * @return list<PostingReference>
     */
    private function references(array $postings): array
    {
        if (count($postings) > 10) {
            throw new ValidationException([
                ["field" => "postings", "message" => "Link at most ten existing entries."],
            ]);
        }
        $unique = [];
        foreach ($postings as $reference) {
            $key = (string) $reference->account . "/" . $reference->operation->value;
            if (isset($unique[$key])) {
                throw new ValidationException([["field" => "postings", "message" => "Link each entry only once."]]);
            }
            $unique[$key] = $reference;
        }
        ksort($unique, SORT_STRING);
        return array_values($unique);
    }

    /** Retained operational evidence of existing facts at the verified account position; posts no money.
     * @param list<PostingReference> $postings
     * @return list<array<string,mixed>>
     */
    private function verifyPostings(FinancialReview $review, array $postings): array
    {
        $budget = new HistoryReadBudget();
        $accounts = $result = [];
        foreach ($postings as $p) {
            $account = $accounts[(string) $p->account] ??= $this->accounts->get($p->account, $budget);
            if ($account->studentId()->value !== $review->student->value) {
                throw new ValidationException([
                    ["field" => "postings", "message" => "Choose an account belonging to this student."],
                ]);
            }
            if ($account->playhead() !== $p->position) {
                throw new ConcurrentModificationException("Refresh linked entries before completing this review.");
            }
            $entry = $account->entry($p->operation);
            if ($entry === null) {
                throw new ValidationException([
                    ["field" => "postings", "message" => "Choose an existing entry from the account statement."],
                ]);
            }
            $result[] = $p->values() + [
                "term_id" => $account->termId()->value,
                "type" => $entry["type"],
                "minor" => $entry["minor"],
                "currency" => $entry["currency"],
                "reversed" => $entry["reversed"],
            ];
        }
        return $result;
    }

    private function staff(?EntityId $expected = null, bool $accounts = false): EntityId
    {
        $actor = $this->authorize("sis:finance:post", $expected);
        if ($accounts) {
            $this->authorize("sis:finance:read", $actor);
        }
        return $actor;
    }

    private function canReadAccounts(EntityId $actor): bool
    {
        try {
            $this->authorize("sis:finance:read", $actor);
            return true;
        } catch (AccessDeniedException) {
            return false;
        }
    }

    private function authorize(string $permission, ?EntityId $expected = null): EntityId
    {
        $actor = $this->access->requirePermission($permission);
        if ($expected !== null && $actor->value !== $expected->value) {
            throw new AccessDeniedException("The finance reviewer changed.");
        }
        return $actor;
    }

    private function source(EntityId $student, EntityId $hiatus): StudentHiatus
    {
        $source = $this->hiatuses->find($hiatus);
        if ($source === null || $source->studentId->value !== $student->value) {
            throw new RecordNotFoundException("Academic case not found.");
        }
        return $source;
    }

    /** @return array<string, mixed> */
    private function metadata(FinancialReview $review): array
    {
        return [
            "id" => $review->id->value,
            "status" => $review->status,
            "created_at" => $review->createdAt,
            "office" => "Finance",
            "assigned" => $review->assignedTo !== null,
        ];
    }

    /** @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function payload(#[\SensitiveParameter] array $row): array
    {
        return json_decode($this->cipher->open($row["encrypted_content"]), true, 16, JSON_THROW_ON_ERROR);
    }

    private function now(): string
    {
        return $this->clock
            ->now()
            ->setTimezone(new DateTimeZone("UTC"))
            ->format(DATE_ATOM);
    }
}
