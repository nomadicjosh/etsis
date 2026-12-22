<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transcript\Service\TranscriptDesignService;

/** The service authorizes, locks, verifies and audits. */
final readonly class TranscriptLayoutReceiptQueryHandler implements QueryHandler
{
    public function __construct(private TranscriptDesignService $layouts)
    {
    }

    public function handle(TranscriptLayoutReceiptQuery|Query $query): array
    {
        /** @var TranscriptLayoutReceiptQuery $query */
        return $this->layouts->receipt($query->id, $query->operation);
    }
}
