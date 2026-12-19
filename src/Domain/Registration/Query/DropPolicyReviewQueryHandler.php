<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\DropPolicyService;

final readonly class DropPolicyReviewQueryHandler implements QueryHandler
{
    public function __construct(private DropPolicyService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(DropPolicyReviewQuery|Query $query): array
    {
        /** @var DropPolicyReviewQuery $q */
        $q = $query;
        return $this->service->review(
            $q->term,
            $q->version,
            $q->windows,
            $q->reason,
            $q->section,
            $q->grace,
            $q->inherit,
        );
    }
}
