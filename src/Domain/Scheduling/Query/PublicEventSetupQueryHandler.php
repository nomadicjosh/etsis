<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Scheduling\Service\PublicEventService;

final readonly class PublicEventSetupQueryHandler implements QueryHandler
{
    public function __construct(
        private PublicEventService $service,
    ) {
    }

    public function handle(PublicEventSetupQuery|Query $query): array
    {
        /** @var PublicEventSetupQuery $query */
        return $this->service->setup($query->booking);
    }
}
