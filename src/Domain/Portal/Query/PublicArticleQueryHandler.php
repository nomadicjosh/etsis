<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\CampusService;

final readonly class PublicArticleQueryHandler implements QueryHandler
{
    public function __construct(
        private CampusService $campus,
    ) {
    }

    public function handle(PublicArticleQuery|Query $query): array
    {
        /** @var PublicArticleQuery $query */
        return $this->campus->article($query->code);
    }
}
