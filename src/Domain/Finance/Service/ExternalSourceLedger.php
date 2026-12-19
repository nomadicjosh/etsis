<?php

declare(strict_types=1);

namespace Domain\Finance\Service;

use Codefy\Domain\EventSourcing\DomainEvent;
use Domain\Finance\Journal;
use Domain\Finance\ValueObject\AccountSource;
use Domain\Finance\ValueObject\SourcePostingTarget;
use Domain\Shared\EventSourcing\StoredEvent;

/**
 * Finance-owned ledger port for postings and journals funded by another context, such as aid or grants.
 * Implementations verify the originating protected history and fail closed; Finance owns only the double entry.
 */
interface ExternalSourceLedger
{
    /**
     * The verified counterpart, and any paired offset lines, for an externally funded account posting.
     *
     * @param array<string, mixed> $book the ledger book definition in force for the posting
     */
    public function posting(
        DomainEvent $event,
        #[\SensitiveParameter] AccountSource $source,
        array $book,
    ): SourcePostingTarget;

    /**
     * The verified counterpart of an originating return that reversed an externally funded posting.
     *
     * @param array<string, mixed> $book
     * @param array{type:string,minor:int,counterpart_id:string} $original the reversed posting's accepted basis
     * @return array{id:string}&array<string, mixed>
     */
    public function reversal(DomainEvent $event, string $returnKey, array $book, array $original): array;

    /**
     * Verifies an automatic journal whose accounting source kind belongs to the originating context.
     * Returns the journal's net effect on the receivable.
     *
     * @param array<string, mixed> $source the journal's recorded accounting source
     */
    public function journal(
        array $source,
        Journal $journal,
        StoredEvent $stored,
        int $net,
        LedgerControl $control,
    ): int;
}
