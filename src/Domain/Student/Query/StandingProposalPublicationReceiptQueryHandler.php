<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StandingProposalPolicyService;

/** The service authorizes, locks, verifies and audits. */
final readonly class StandingProposalPublicationReceiptQueryHandler implements QueryHandler
{
    public function __construct(private StandingProposalPolicyService $policies)
    {
    }

    public function handle(StandingProposalPublicationReceiptQuery|Query $query): array
    {
        /** @var StandingProposalPublicationReceiptQuery $query */
        return $this->policies->publicationReceipt($query->publication);
    }
}
