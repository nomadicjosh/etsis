<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\CampusContentService;

final readonly class CampusContentAudienceProgramsQueryHandler implements QueryHandler
{
    public function __construct(
        private CampusContentService $content,
    ) {
    }

    public function handle(CampusContentAudienceProgramsQuery|Query $query): array
    {
        /** @var CampusContentAudienceProgramsQuery $query */
        return $this->content->audiencePrograms($query->search, $query->after);
    }
}
