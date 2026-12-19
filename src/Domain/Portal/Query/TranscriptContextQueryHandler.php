<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\CampusService;

final readonly class TranscriptContextQueryHandler implements QueryHandler
{
    public function __construct(
        private CampusService $campus,
    ) {
    }

    public function handle(TranscriptContextQuery|Query $query): array
    {
        /** @var TranscriptContextQuery $query */
        return $this->campus->transcriptContext($query->expectedPerson);
    }
}
