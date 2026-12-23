<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Scheduling\Service\PublicEventService;

final readonly class PublicEventContextQueryHandler implements QueryHandler
{
    public function __construct(
        private PublicEventService $service,
    ) {
    }

    public function handle(PublicEventContextQuery|Query $query): array
    {
        /** @var PublicEventContextQuery $query */
        return $this->service->context();
    }
}
