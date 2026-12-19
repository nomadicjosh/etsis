<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\DropPolicyService;

final readonly class PublishedDropPolicyQueryHandler implements QueryHandler
{
    public function __construct(private DropPolicyService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(PublishedDropPolicyQuery|Query $query): array
    {
        /** @var PublishedDropPolicyQuery $q */
        $q = $query;
        return $this->service->publication($q->term, $q->token, $q->section);
    }
}
