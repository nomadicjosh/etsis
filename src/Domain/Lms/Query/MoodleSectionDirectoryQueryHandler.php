<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Lms\Service\MoodleSectionSyncService;

final readonly class MoodleSectionDirectoryQueryHandler implements QueryHandler
{
    public function __construct(
        private MoodleSectionSyncService $sections,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(MoodleSectionDirectoryQuery|Query $query): array
    {
        /** @var MoodleSectionDirectoryQuery $query */
        return $this->sections->directory($query->search);
    }
}
