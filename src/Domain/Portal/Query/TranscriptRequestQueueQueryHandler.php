<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\CampusService;

final readonly class TranscriptRequestQueueQueryHandler implements QueryHandler
{
    public function __construct(
        private CampusService $campus,
    ) {
    }

    public function handle(TranscriptRequestQueueQuery|Query $query): array
    {
        /** @var TranscriptRequestQueueQuery $query */
        return $this->campus->transcriptQueue($query->after);
    }
}
