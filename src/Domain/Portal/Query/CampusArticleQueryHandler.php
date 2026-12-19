<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\CampusService;

final readonly class CampusArticleQueryHandler implements QueryHandler
{
    public function __construct(
        private CampusService $campus,
    ) {
    }

    public function handle(CampusArticleQuery|Query $query): array
    {
        /** @var CampusArticleQuery $query */
        return $this->campus->campusArticle($query->code, $query->expectedPerson);
    }
}
