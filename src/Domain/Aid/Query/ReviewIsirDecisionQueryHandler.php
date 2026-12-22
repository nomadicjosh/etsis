<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\IsirService;

/** The service authorizes, locks, verifies and audits. */
final readonly class ReviewIsirDecisionQueryHandler implements QueryHandler
{
    public function __construct(private IsirService $isir)
    {
    }

    /** @return array<string, mixed> */
    public function handle(ReviewIsirDecisionQuery|Query $query): array
    {
        /** @var ReviewIsirDecisionQuery $query */
        return $this->isir->review(
            $query->id,
            $query->version,
            $query->action,
            $query->choice,
            $query->reason,
            $query->verified,
        );
    }
}
