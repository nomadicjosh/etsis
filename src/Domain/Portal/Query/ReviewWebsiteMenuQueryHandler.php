<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\NavigationService;

final readonly class ReviewWebsiteMenuQueryHandler implements QueryHandler
{
    public function __construct(
        private NavigationService $menus,
    ) {
    }

    public function handle(ReviewWebsiteMenuQuery|Query $query): array
    {
        /** @var ReviewWebsiteMenuQuery $query */
        return $this->menus->review(
            $query->slot,
            $query->revision,
        );
    }
}
