<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transcript\Service\TranscriptCalculationPolicyService;

/** The service authorizes, locks, verifies and audits. */
final readonly class TranscriptCalculationPolicyEditorQueryHandler implements QueryHandler
{
    public function __construct(private TranscriptCalculationPolicyService $policies)
    {
    }

    public function handle(TranscriptCalculationPolicyEditorQuery|Query $query): array
    {
        /** @var TranscriptCalculationPolicyEditorQuery $query */
        return $this->policies->editor();
    }
}
