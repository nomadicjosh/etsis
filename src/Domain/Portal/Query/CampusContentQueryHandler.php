<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\CampusContentService;

final readonly class CampusContentQueryHandler implements QueryHandler
{
    public function __construct(
        private CampusContentService $content,
    ) {
    }

    public function handle(CampusContentQuery|Query $query): array
    {
        /** @var CampusContentQuery $query */
        return $this->content->get($query->id);
    }
}
