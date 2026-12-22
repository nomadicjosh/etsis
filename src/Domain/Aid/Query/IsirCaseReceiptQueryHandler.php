<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\IsirCaseService;

/** The service authorizes, locks, verifies and audits. */
final readonly class IsirCaseReceiptQueryHandler implements QueryHandler
{
    public function __construct(private IsirCaseService $cases)
    {
    }

    public function handle(IsirCaseReceiptQuery|Query $query): ?array
    {
        /** @var IsirCaseReceiptQuery $query */
        return $this->cases->receipt($query->id, $query->operation);
    }
}
