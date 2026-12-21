<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StandingProposalPolicyService;

/** The service authorizes, locks, verifies and audits. */
final readonly class StandingProposalTargetsQueryHandler implements QueryHandler
{
    public function __construct(private StandingProposalPolicyService $policies)
    {
    }

    public function handle(StandingProposalTargetsQuery|Query $query): array
    {
        /** @var StandingProposalTargetsQuery $query */
        return $this->policies->targets($query->kind, $query->search, $query->after);
    }
}
