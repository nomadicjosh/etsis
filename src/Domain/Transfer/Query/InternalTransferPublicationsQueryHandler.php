<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transfer\Service\InternalTransferService;

final readonly class InternalTransferPublicationsQueryHandler implements QueryHandler
{
    public function __construct(private InternalTransferService $service)
    {
    }

    public function handle(InternalTransferPublicationsQuery|Query $query): array
    {
        /** @var InternalTransferPublicationsQuery $query */
        return $this->service->publications($query->student, $query->assignment, $query->course, $query->cursor);
    }
}
