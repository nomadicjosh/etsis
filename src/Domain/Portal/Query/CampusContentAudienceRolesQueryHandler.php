<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\CampusContentService;

final readonly class CampusContentAudienceRolesQueryHandler implements QueryHandler
{
    public function __construct(
        private CampusContentService $content,
    ) {
    }

    public function handle(CampusContentAudienceRolesQuery|Query $query): array
    {
        /** @var CampusContentAudienceRolesQuery $query */
        return $this->content->audienceRoles($query->search, $query->after);
    }
}
