<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transcript\Service\TranscriptCalculationPolicyService;

/** The service authorizes, locks, verifies and audits. */
final readonly class TranscriptCalculationProfileIdQueryHandler implements QueryHandler
{
    public function __construct(private TranscriptCalculationPolicyService $policies)
    {
    }

    public function handle(TranscriptCalculationProfileIdQuery|Query $query): string
    {
        /** @var TranscriptCalculationProfileIdQuery $query */
        return $this->policies->profileId()->value;
    }
}
