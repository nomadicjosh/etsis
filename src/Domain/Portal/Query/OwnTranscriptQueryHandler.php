<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\CampusService;

final readonly class OwnTranscriptQueryHandler implements QueryHandler
{
    public function __construct(
        private CampusService $campus,
    ) {
    }

    public function handle(OwnTranscriptQuery|Query $query): array
    {
        /** @var OwnTranscriptQuery $query */
        return $this->campus->transcript($query->student, $query->continuingEducation);
    }
}
