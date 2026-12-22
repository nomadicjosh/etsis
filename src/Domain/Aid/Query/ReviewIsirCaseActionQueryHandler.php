<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\IsirCaseService;

/** The service authorizes, locks, verifies and audits. */
final readonly class ReviewIsirCaseActionQueryHandler implements QueryHandler
{
    public function __construct(private IsirCaseService $cases)
    {
    }

    /** @return array<string, mixed> */
    public function handle(ReviewIsirCaseActionQuery|Query $query): array
    {
        /** @var ReviewIsirCaseActionQuery $query */
        return $this->cases->review(
            $query->id,
            $query->version,
            $query->action,
            $query->input,
            $query->reason,
            $query->confirmed,
        );
    }
}
