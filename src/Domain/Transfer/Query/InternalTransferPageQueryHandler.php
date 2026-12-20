<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transfer\Service\InternalTransferService;

final readonly class InternalTransferPageQueryHandler implements QueryHandler
{
    public function __construct(private InternalTransferService $service)
    {
    }

    public function handle(InternalTransferPageQuery|Query $query): array
    {
        /** @var InternalTransferPageQuery $query */
        return $this->service->page($query->student, $query->assignment, $query->after);
    }
}
