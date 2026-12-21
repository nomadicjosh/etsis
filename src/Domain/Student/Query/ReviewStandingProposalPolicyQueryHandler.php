<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StandingProposalPolicyService;

/** The service authorizes, locks, verifies and audits. */
final readonly class ReviewStandingProposalPolicyQueryHandler implements QueryHandler
{
    public function __construct(private StandingProposalPolicyService $policies)
    {
    }

    public function handle(ReviewStandingProposalPolicyQuery|Query $query): array
    {
        /** @var ReviewStandingProposalPolicyQuery $query */
        return $this->policies->review($query->rules, $query->version, $query->reason);
    }
}
