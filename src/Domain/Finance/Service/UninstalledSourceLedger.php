<?php

declare(strict_types=1);

namespace Domain\Finance\Service;

use Codefy\Domain\EventSourcing\DomainEvent;
use Domain\Finance\Journal;
use Domain\Finance\ValueObject\AccountSource;
use Domain\Finance\ValueObject\SourcePostingTarget;
use Domain\Shared\EventSourcing\StoredEvent;
use DomainException;

/** Fails closed when no originating context is installed to verify an externally funded ledger source. */
final readonly class UninstalledSourceLedger implements ExternalSourceLedger
{
    public function posting(
        DomainEvent $event,
        #[\SensitiveParameter] AccountSource $source,
        array $book,
    ): SourcePostingTarget {
        throw self::missing();
    }

    public function reversal(DomainEvent $event, string $returnKey, array $book, array $original): array
    {
        throw self::missing();
    }

    public function journal(
        array $source,
        Journal $journal,
        StoredEvent $stored,
        int $net,
        LedgerControl $control,
    ): int {
        throw self::missing();
    }

    private static function missing(): DomainException
    {
        return new DomainException('The originating context of this ledger source is not installed.');
    }
}
