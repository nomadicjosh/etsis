<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\DropPolicyService;

final readonly class DropPolicyQueryHandler implements QueryHandler
{
    public function __construct(private DropPolicyService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(DropPolicyQuery|Query $query): array
    {
        /** @var DropPolicyQuery $q */
        $q = $query;
        return $this->service->show($q->term, $q->section);
    }
}
