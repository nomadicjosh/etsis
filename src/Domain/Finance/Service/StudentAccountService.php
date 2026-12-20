<?php

declare(strict_types=1);

namespace Domain\Finance\Service;

use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\Dto\StudentAccountProfile;
use Domain\Finance\Enum\EntryType;
use Domain\Finance\Repository\AccountRepository;
use Domain\Finance\StudentAccount;
use Domain\Finance\ValueObject\AccountId;
use Domain\Finance\ValueObject\Money;
use Domain\Finance\ValueObject\PaymentDetails;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\ValueObject\EntityId;

final readonly class StudentAccountService
{
    public function __construct(
        private AccountRepository $accounts,
        private AdmissionsRepository $admissions,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private FinancialCommandPolicy $commands,
        private AuditTrail $audit,
    ) {
    }

    public function open(
        EntityId $studentId,
        EntityId $termId,
        string $currency,
        ?AccountId $id = null,
    ): StudentAccount {
        $actor = $this->access->requirePermission('sis:finance:post');
        return $this->transactions->run(function () use ($studentId, $termId, $currency, $actor, $id): StudentAccount {
            $this->admissions->student($studentId);
            $account = StudentAccount::open($id ?? new AccountId(), $studentId, $termId, $currency);
            $id = new EntityId((string) $account->aggregateId());
            $this->commands->assertActor($actor, 'sis:finance:post');
            $this->accounts->save($account, $this->commands->context(
                $actor,
                $id,
                'Student billing account opened by staff.'
            ));
            $this->audit->record($actor, 'account.opened', $id);
            $this->commands->assertActor($actor, 'sis:finance:post');
            return $account;
        });
    }

    /**
     * A repeated monetary operation returns the original posting; it cannot replace its original reason.
     *
     * @return array{status:string}
     */
    public function post(
        AccountId $id,
        EntityId $operationId,
        EntryType $type,
        Money $amount,
        int $position,
        #[\SensitiveParameter] string $reason,
        #[\SensitiveParameter] ?PaymentDetails $paymentDetails = null,
    ): array {
        $actor = $this->access->requirePermission('sis:finance:post');
        $reason = $this->commands->reason($reason);
        return $this->transactions->run(function () use (
            $id,
            $operationId,
            $type,
            $amount,
            $position,
            $reason,
            $actor,
            $paymentDetails,
        ): array {
            $account = $this->accounts->get($id);
            $existing = $account->entry($operationId) !== null;
            if (!$existing) {
                $this->commands->assertPosition($account->playhead(), $position);
            }
            $this->commands->assertActor($actor, 'sis:finance:post');
            $account->post($operationId, $type, $amount, $actor, staffRecorded: true, paymentDetails: $paymentDetails);
            if (!$existing) {
                $this->accounts->save($account, $this->commands->context($actor, $operationId, $reason));
                $this->audit->record($actor, 'account.entry_posted', $operationId);
            }
            $this->commands->assertActor($actor, 'sis:finance:post');
            return ['status' => $existing ? 'already_recorded' : 'posted'];
        });
    }

    /** @return array{status:string} */
    public function reverse(
        AccountId $id,
        EntityId $operationId,
        int $position,
        #[\SensitiveParameter] string $reason,
    ): array {
        $actor = $this->access->requirePermission('sis:finance:post');
        $reason = $this->commands->reason($reason);
        return $this->transactions->run(function () use ($id, $operationId, $position, $reason, $actor): array {
            $account = $this->accounts->get($id);
            $existing = $account->entry($operationId)['reversed'] ?? false;
            if (!$existing) {
                $this->commands->assertPosition($account->playhead(), $position);
            }
            $this->commands->assertActor($actor, 'sis:finance:post');
            $account->reverse($operationId, $actor);
            if (!$existing) {
                $this->accounts->save($account, $this->commands->context($actor, $operationId, $reason));
                $this->audit->record($actor, 'account.entry_reversed', $operationId);
            }
            $this->commands->assertActor($actor, 'sis:finance:post');
            return ['status' => $existing ? 'already_recorded' : 'reversed'];
        });
    }

    /** Whether this account already holds the operation a staff posting would record; it records nothing. */
    public function entryRecorded(AccountId $id, EntityId $operationId): bool
    {
        $actor = $this->access->requirePermission('sis:finance:post');
        $recorded = $this->accounts->get($id)->entry($operationId) !== null;
        $this->commands->assertActor($actor, 'sis:finance:post');
        return $recorded;
    }

    /** Whether the entry a staff reversal names is already reversed; it records nothing. */
    public function entryReversed(AccountId $id, EntityId $operationId): bool
    {
        $actor = $this->access->requirePermission('sis:finance:post');
        $reversed = (bool) ($this->accounts->get($id)->entry($operationId)['reversed'] ?? false);
        $this->commands->assertActor($actor, 'sis:finance:post');
        return $reversed;
    }

    public function account(AccountId $id): StudentAccount
    {
        return $this->accountProfile($id)->account;
    }

    public function accountProfile(AccountId $id, ?HistoryReadBudget $budget = null): StudentAccountProfile
    {
        $actor = $this->access->authenticatedUserId();
        $account = $this->accounts->get($id, $budget);
        $student = $this->admissions->student($account->studentId());
        $person = $this->admissions->person($student->personId);
        $reader = $this->access->requireOwnerOrPermission($person->ownerUserId, 'sis:finance:read');
        if ($reader->value !== $actor->value) {
            throw new AccessDeniedException('The financial reader changed.');
        }

        return new StudentAccountProfile($account, $person);
    }
}
