<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\CampusService;

final readonly class TranscriptRequestQueryHandler implements QueryHandler
{
    public function __construct(
        private CampusService $campus,
    ) {
    }

    public function handle(TranscriptRequestQuery|Query $query): array
    {
        /** @var TranscriptRequestQuery $query */
        return $this->campus->transcriptRequest($query->request);
    }
}
