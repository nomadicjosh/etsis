<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Scheduling\Service\BookingCategoryService;

final readonly class BookingCategoryQueryHandler implements QueryHandler
{
    public function __construct(private BookingCategoryService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(BookingCategoryQuery|Query $query): array
    {
        /** @var BookingCategoryQuery $query */
        $q = $query;
        return $this->service->view($q->id);
    }
}
