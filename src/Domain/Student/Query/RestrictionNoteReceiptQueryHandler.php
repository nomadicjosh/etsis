<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\RestrictionService;

/** The service authorizes, locks, verifies and audits. */
final readonly class RestrictionNoteReceiptQueryHandler implements QueryHandler
{
    public function __construct(private RestrictionService $restrictions)
    {
    }

    public function handle(RestrictionNoteReceiptQuery|Query $query): bool
    {
        /** @var RestrictionNoteReceiptQuery $query */
        $this->restrictions->noteReceipt($query->id, $query->operation, $query->note);
        return true;
    }
}
