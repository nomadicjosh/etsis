<?php

declare(strict_types=1);

namespace Domain\Finance\Service;

use Domain\Finance\Enum\EntryType;
use Domain\Finance\StudentAccount;
use Domain\Finance\ValueObject\JournalId;
use Domain\Finance\ValueObject\PaymentDetails;
use Domain\Shared\ValueObject\EntityId;

/**
 * Finance-owned posting port for one kind of externally funded account posting.
 * Implementations are pure: they interpret recorded facts and never read storage, so accounts replay the
 * same way in every process. Ledger verification against originating history belongs to AccountSourceJournal.
 */
interface AccountSourceKind
{
    /** One of AccountSource::KEYS. */
    public function key(): string;

    /**
     * Throws when recorded facts do not have this source's exact shape.
     *
     * @param array<string, mixed> $facts
     */
    public function validate(#[\SensitiveParameter] array $facts): void;

    /** @param array<string, mixed> $facts */
    public function operation(#[\SensitiveParameter] array $facts): EntityId;

    /** @param array<string, mixed> $facts */
    public function type(#[\SensitiveParameter] array $facts): EntryType;

    /**
     * Whether an unreversed posting prevents unallocated ordinary refunds from the account.
     *
     * @param array<string, mixed> $facts
     */
    public function restrictsOrdinaryRefunds(#[\SensitiveParameter] array $facts): bool;

    /**
     * Whether a refund from this source must fit within the account's available credit.
     *
     * @param array<string, mixed> $facts
     */
    public function limitedByAvailableCredit(#[\SensitiveParameter] array $facts): bool;

    /**
     * Checks a new posting against the account's other retained sources before it is recorded.
     *
     * @param array<string, mixed> $facts
     */
    public function admit(#[\SensitiveParameter] array $facts, StudentAccount $account): void;

    /** @param array<string, mixed> $facts */
    public function paymentDetails(#[\SensitiveParameter] array $facts): ?PaymentDetails;

    /**
     * Read-only links added to the posting's account entry.
     *
     * @param array<string, mixed> $facts
     * @return array<string, mixed>
     */
    public function entryLinks(string $operation, #[\SensitiveParameter] array $facts, StudentAccount $account): array;

    /**
     * A reserved journal identity for this posting's automatic accounting, if the source fixes one.
     *
     * @param array<string, mixed> $facts
     */
    public function journalIdentity(#[\SensitiveParameter] array $facts): ?JournalId;
}
