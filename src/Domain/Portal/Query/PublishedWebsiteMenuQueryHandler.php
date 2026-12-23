<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\NavigationService;

final readonly class PublishedWebsiteMenuQueryHandler implements QueryHandler
{
    public function __construct(
        private NavigationService $menus,
    ) {
    }

    public function handle(PublishedWebsiteMenuQuery|Query $query): array
    {
        /** @var PublishedWebsiteMenuQuery $query */
        return $this->menus->published(
            $query->slot,
            $query->operation,
            $query->revision,
            $query->token,
        );
    }
}
