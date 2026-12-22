<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transcript\Service\TranscriptCalculationPolicyService;

/** The service authorizes, locks, verifies and audits. */
final readonly class TranscriptCalculationPublicationReceiptQueryHandler implements QueryHandler
{
    public function __construct(private TranscriptCalculationPolicyService $policies)
    {
    }

    public function handle(TranscriptCalculationPublicationReceiptQuery|Query $query): array
    {
        /** @var TranscriptCalculationPublicationReceiptQuery $query */
        return $this->policies->publicationReceipt($query->operation);
    }
}
