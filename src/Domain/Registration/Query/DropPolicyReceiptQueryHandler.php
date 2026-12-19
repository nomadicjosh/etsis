<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\DropPolicyService;

final readonly class DropPolicyReceiptQueryHandler implements QueryHandler
{
    public function __construct(private DropPolicyService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(DropPolicyReceiptQuery|Query $query): array
    {
        /** @var DropPolicyReceiptQuery $q */
        $q = $query;
        return $this->service->receipt($q->term, $q->publication, $q->section);
    }
}
