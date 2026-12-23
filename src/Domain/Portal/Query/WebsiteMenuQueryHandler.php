<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\NavigationService;

final readonly class WebsiteMenuQueryHandler implements QueryHandler
{
    public function __construct(
        private NavigationService $menus,
    ) {
    }

    public function handle(WebsiteMenuQuery|Query $query): array
    {
        /** @var WebsiteMenuQuery $query */
        return $this->menus->get(
            $query->slot
        );
    }
}
