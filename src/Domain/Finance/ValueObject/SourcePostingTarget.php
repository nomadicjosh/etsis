<?php

declare(strict_types=1);

namespace Domain\Finance\ValueObject;

use Domain\Finance\LedgerLine;

/** Verified ledger placement for an externally funded account posting. */
final readonly class SourcePostingTarget
{
    /**
     * @param array{id:string}&array<string, mixed> $counterpart the account opposite the receivable
     * @param list<LedgerLine> $offsets paired lines the originating context retains in the same journal
     */
    public function __construct(public array $counterpart, public array $offsets = [])
    {
        new \Domain\Shared\ValueObject\EntityId($counterpart['id'] ?? '');
        $net = 0;
        foreach ($offsets as $line) {
            if (!$line instanceof LedgerLine) {
                throw new \InvalidArgumentException('Offsets must be ledger lines.');
            }
            $net += $line->amount->minor;
        }
        if ($net !== 0) {
            throw new \InvalidArgumentException('Source offsets must balance.');
        }
    }
}
