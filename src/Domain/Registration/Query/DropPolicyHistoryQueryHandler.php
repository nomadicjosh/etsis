<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\DropPolicyService;

final readonly class DropPolicyHistoryQueryHandler implements QueryHandler
{
    public function __construct(private DropPolicyService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(DropPolicyHistoryQuery|Query $query): array
    {
        /** @var DropPolicyHistoryQuery $q */
        $q = $query;
        return $this->service->history($q->term, $q->cursor, $q->section);
    }
}
