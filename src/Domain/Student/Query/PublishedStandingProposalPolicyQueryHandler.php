<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StandingProposalPolicyService;

/** The service authorizes, locks, verifies and audits. */
final readonly class PublishedStandingProposalPolicyQueryHandler implements QueryHandler
{
    public function __construct(private StandingProposalPolicyService $policies)
    {
    }

    public function handle(PublishedStandingProposalPolicyQuery|Query $query): array
    {
        /** @var PublishedStandingProposalPolicyQuery $query */
        return $this->policies->published(
            $query->publication,
            $query->rules,
            $query->version,
            $query->reason,
            $query->reviewToken,
        );
    }
}
