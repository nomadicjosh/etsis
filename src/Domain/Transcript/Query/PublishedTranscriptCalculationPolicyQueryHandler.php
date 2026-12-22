<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transcript\Service\TranscriptCalculationPolicyService;

/** The service authorizes, locks, verifies and audits. */
final readonly class PublishedTranscriptCalculationPolicyQueryHandler implements QueryHandler
{
    public function __construct(private TranscriptCalculationPolicyService $policies)
    {
    }

    public function handle(PublishedTranscriptCalculationPolicyQuery|Query $query): array
    {
        /** @var PublishedTranscriptCalculationPolicyQuery $query */
        return $this->policies->confirmed(
            $query->operation,
            $query->version,
            $query->definition,
            $query->reason,
            $query->revision,
            $query->token,
        );
    }
}
