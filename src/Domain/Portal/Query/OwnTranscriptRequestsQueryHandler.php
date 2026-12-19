<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\CampusService;

final readonly class OwnTranscriptRequestsQueryHandler implements QueryHandler
{
    public function __construct(
        private CampusService $campus,
    ) {
    }

    public function handle(OwnTranscriptRequestsQuery|Query $query): array
    {
        /** @var OwnTranscriptRequestsQuery $query */
        return $this->campus->ownerTranscripts($query->after);
    }
}
