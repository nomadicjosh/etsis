<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StandingProposalPolicyService;

/** The service authorizes, locks, verifies and audits. */
final readonly class StandingProposalPolicyQueryHandler implements QueryHandler
{
    public function __construct(private StandingProposalPolicyService $policies)
    {
    }

    public function handle(StandingProposalPolicyQuery|Query $query): array
    {
        /** @var StandingProposalPolicyQuery $query */
        return $this->policies->view();
    }
}
