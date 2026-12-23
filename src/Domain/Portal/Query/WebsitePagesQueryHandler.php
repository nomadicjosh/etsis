<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\PagePublicationService;

final readonly class WebsitePagesQueryHandler implements QueryHandler
{
    public function __construct(
        private PagePublicationService $pages,
    ) {
    }

    public function handle(WebsitePagesQuery|Query $query): array
    {
        /** @var WebsitePagesQuery $query */
        return $this->pages->directory(
            $query->after
        );
    }
}
