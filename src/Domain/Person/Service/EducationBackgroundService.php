<?php

declare(strict_types=1);

namespace Domain\Person\Service;

use Domain\Audit\Repository\AuditTrail;
use Domain\Person\Repository\EducationBackgroundRepository;
use Domain\Person\Repository\PersonProfileRepository;
use Domain\Person\ValueObject\EducationBackground;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\ValueObject\DerivedIdentity;
use Domain\Shared\ValueObject\EntityId;

/** Person-owned education and admissions feedback share one protected profile history. */
final readonly class EducationBackgroundService
{
    public function __construct(
        private EducationBackgroundRepository $background,
        private PersonProfileRepository $rows,
        private ProfileLedger $history,
        private PersonProfileAccess $authorization,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
    ) {
    }

    /** @return array{entries:list<array<string,string>>,version:int} */
    public function view(EntityId $person): array
    {
        return $this->viewAs($person, false);
    }

    /** @return array{entries:list<array<string,string>>,version:int} */
    public function staffView(EntityId $person): array
    {
        return $this->viewAs($person, true);
    }

    /** @return array{entries:list<array<string,string>>,version:int} */
    private function viewAs(EntityId $expectedPerson, bool $staff): array
    {
        $actor = $this->authorization->actor();
        $person = $this->authorization->person($actor, $expectedPerson, $staff);
        $current = $this->background->current($person->id);
        $this->history->verifyEducation($person, $current);
        $this->authorization->person($actor, $expectedPerson, $staff);
        return $current?->facts() ?? ['entries' => [], 'version' => 0];
    }

    private function instruction(
        #[\SensitiveParameter] array $entries,
        int $version,
        #[\SensitiveParameter] string $reason,
        bool $staff,
        string $action,
        string $entryKey,
    ): array {
        $review = $action !== 'details_updated';
        if ($version < 0 || $version === PHP_INT_MAX) {
            throw new ValidationException([['field' => 'version', 'message' => 'Reload the educational background.']]);
        }
        if (!$review && $version === 0 && trim($reason) === '') {
            $reason = $staff ? 'Educational background first recorded by staff.'
            : 'Educational background first supplied by the account owner.';
        }
        $reason = EducationBackground::reason($reason);
        $input = $review ? null : EducationBackground::fromInput($entries, $version + 1);
        $intent = ProfileLedger::intent([$version, $input?->facts(), $action, $entryKey, $reason, $staff]);
        return [$input, $reason, $intent];
    }

    public function receipt(
        ?EntityId $staffPerson,
        int $version,
        #[\SensitiveParameter] ?array $submission = null,
        ?EntityId $expectedOwner = null,
    ): ?array {
        $actor = $this->authorization->actor();
        $staff = $staffPerson !== null;
        $person = $this->authorization->person($actor, $staffPerson ?? $expectedOwner, $staff);
        $expected = null;
        if ($submission !== null) {
            $action = $submission['action'];
            if ($action !== 'details_updated') {
                if (!$staff || !in_array($action, ['reviewed', 'changes_requested'], true)) {
                    throw new AccessDeniedException();
                }
                $this->reviewer($actor);
            }
            [, , $expected] = $this->instruction(
                $submission['entries'],
                $version - 1,
                $submission['reason'],
                $staff,
                $action,
                $submission['entry_key'],
            );
        }
        return $this->transactions->run(function () use ($person, $staff, $actor, $expected, $version): ?array {
            if ($staff) {
                $this->authorization->lockStaffRoles();
            }
            $this->rows->lock($person->id);
            $current = $this->authorization->person($actor, $person->id, $staff);
            $receipt = $this->history->educationDecision(
                $current,
                $this->background->current($current->id),
                $actor,
                $version,
                $staff,
                $expected,
            );
            if ($receipt === null) {
                return null;
            }
            $review = $receipt['action'] !== 'details_updated';
            if ($review) {
                $this->reviewer($actor);
            }
            $this->audit->record($actor, 'person.education_receipt', $person->id);
            $current = $this->authorization->person($actor, $person->id, $staff);
            if ($review) {
                $this->reviewer($actor);
            }
            $verified = $this->history->educationDecision(
                $current,
                $this->background->current($current->id),
                $actor,
                $version,
                $staff,
                $expected,
            );
            if ($verified !== $receipt) {
                throw new CorruptHistoryException();
            }
            return $receipt + ['person_id' => $person->id->value];
        });
    }

    /** @param array<mixed> $entries */
    public function save(
        #[\SensitiveParameter] array $entries,
        int $version,
        #[\SensitiveParameter] string $reason,
        ?EntityId $expectedOwner = null,
    ): int {
        return $this->change($entries, $version, $reason, expectedOwner: $expectedOwner);
    }

    /** @param array<mixed> $entries */
    public function staffSave(
        EntityId $person,
        #[\SensitiveParameter] array $entries,
        int $version,
        #[\SensitiveParameter] string $reason
    ): int {
        return $this->change($entries, $version, $reason, $person);
    }

    public function review(
        EntityId $person,
        string $entryKey,
        string $status,
        int $version,
        #[\SensitiveParameter] string $feedback
    ): int {
        if (!in_array($status, ['reviewed', 'changes_requested'], true)) {
            throw new ValidationException([['field' => 'review_status', 'message' => 'Choose a review outcome.']]);
        }
        return $this->change([], $version, $feedback, $person, $status, $entryKey);
    }

    /** @param array<mixed> $entries */
    private function change(
        #[\SensitiveParameter] array $entries,
        int $version,
        #[\SensitiveParameter] string $reason,
        ?EntityId $staffPerson = null,
        string $action = 'details_updated',
        string $entryKey = '',
        ?EntityId $expectedOwner = null,
    ): int {
        $actor = $this->authorization->actor();
        $staff = $staffPerson !== null;
        $person = $this->authorization->person($actor, $staffPerson ?? $expectedOwner, $staff);
        $review = $action !== 'details_updated';
        if ($review) {
            $this->reviewer($actor);
        }
        [$input, $reason, $intent] = $this->instruction($entries, $version, $reason, $staff, $action, $entryKey);
        $operation = self::operation($person->id, $actor, $intent);
        return $this->transactions->run(function () use (
            $actor,
            $person,
            $staff,
            $review,
            $version,
            $reason,
            $input,
            $intent,
            $operation,
            $action,
            $entryKey
        ): int {
            if ($staff) {
                $this->authorization->lockStaffRoles();
            }
            $this->rows->lock($person->id);
            $currentPerson = $this->authorization->person($actor, $person->id, $staff);
            if ($review) {
                $this->reviewer($actor);
            }
            $receipt = $this->history->educationReceipt($person->id, $operation, $actor, $intent);
            if ($receipt !== null) {
                $this->authorization->person($actor, $person->id, $staff);
                if ($review) {
                    $this->reviewer($actor);
                }
                return $receipt->version;
            }
            $before = $this->background->current($person->id);
            if (($before?->version ?? 0) !== $version) {
                throw new ConcurrentModificationException('The educational background changed. Reload before saving.');
            }
            if ($review && $before === null) {
                throw new ValidationException([['field' => 'entry_key', 'message' => 'Add an institution first.']]);
            }
            $details = array_map(static fn (array $row): array =>
                array_intersect_key($row, array_flip(EducationBackground::FIELDS)), $input?->entries ?? []);
            $next = $review ? $before->review($entryKey, $action, $reason)
                : EducationBackground::fromInput($details, $version + 1, $before);
            $changed = $this->history->recordEducation(
                $currentPerson,
                $before,
                $next,
                $operation,
                $actor,
                $intent,
                $action,
                $entryKey,
                $reason
            );
            if ($changed) {
                $this->background->save($person->id, $next, $version);
                $this->audit->record($actor, 'person.education_' . $action, $person->id);
            }
            $verifiedPerson = $this->authorization->person($actor, $person->id, $staff);
            if ($review) {
                $this->reviewer($actor);
            }
            if ($changed) {
                $verified = $this->history->educationDecision(
                    $verifiedPerson,
                    $this->background->current($verifiedPerson->id),
                    $actor,
                    $next->version,
                    $staff,
                    $intent,
                );
                if ($verified === null) {
                    throw new CorruptHistoryException();
                }
            }
            return $changed ? $next->version : $version;
        });
    }

    /**
     * The version an identical instruction from this actor left: its recorded version, or the reviewed version
     * when the instruction changed nothing. Same authorization as the change; it records nothing.
     *
     * @param array<mixed> $entries
     */
    public function savedVersion(
        #[\SensitiveParameter] array $entries,
        int $version,
        #[\SensitiveParameter] string $reason,
        ?EntityId $staffPerson = null,
        string $action = 'details_updated',
        string $entryKey = '',
        ?EntityId $expectedOwner = null,
    ): int {
        $actor = $this->authorization->actor();
        $staff = $staffPerson !== null;
        $person = $this->authorization->person($actor, $staffPerson ?? $expectedOwner, $staff);
        $review = $action !== 'details_updated';
        if ($review) {
            $this->reviewer($actor);
        }
        [, , $intent] = $this->instruction($entries, $version, $reason, $staff, $action, $entryKey);
        $operation = self::operation($person->id, $actor, $intent);
        return $this->transactions->run(function () use (
            $actor,
            $person,
            $staff,
            $review,
            $version,
            $intent,
            $operation
        ): int {
            if ($staff) {
                $this->authorization->lockStaffRoles();
            }
            $this->rows->lock($person->id);
            $this->authorization->person($actor, $person->id, $staff);
            if ($review) {
                $this->reviewer($actor);
            }
            return $this->history->educationReceipt($person->id, $operation, $actor, $intent)?->version ?? $version;
        });
    }

    private static function operation(EntityId $person, EntityId $actor, string $intent): EntityId
    {
        return DerivedIdentity::from($person, 'person.education:' . $actor->value . ':' . $intent);
    }

    private function reviewer(EntityId $actor): void
    {
        if ($this->access->requirePermission('sis:admissions:manage')->value !== $actor->value) {
            throw new AccessDeniedException('The admissions reviewer changed.');
        }
    }
}
