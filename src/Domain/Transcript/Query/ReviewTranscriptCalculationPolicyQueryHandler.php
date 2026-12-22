<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transcript\Service\TranscriptCalculationPolicyService;

/** The service authorizes, locks, verifies and audits. */
final readonly class ReviewTranscriptCalculationPolicyQueryHandler implements QueryHandler
{
    public function __construct(private TranscriptCalculationPolicyService $policies)
    {
    }

    public function handle(ReviewTranscriptCalculationPolicyQuery|Query $query): array
    {
        /** @var ReviewTranscriptCalculationPolicyQuery $query */
        return $this->policies->review($query->version, $query->definition, $query->reason);
    }
}
