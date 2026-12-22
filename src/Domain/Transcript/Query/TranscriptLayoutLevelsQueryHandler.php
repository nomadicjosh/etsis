<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transcript\Service\TranscriptDesignService;

/** The service authorizes, locks, verifies and audits. */
final readonly class TranscriptLayoutLevelsQueryHandler implements QueryHandler
{
    public function __construct(private TranscriptDesignService $layouts)
    {
    }

    public function handle(TranscriptLayoutLevelsQuery|Query $query): array
    {
        /** @var TranscriptLayoutLevelsQuery $query */
        return $this->layouts->levels($query->search, $query->after);
    }
}
