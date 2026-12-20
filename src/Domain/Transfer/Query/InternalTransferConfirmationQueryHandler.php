<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transfer\Service\InternalTransferService;

final readonly class InternalTransferConfirmationQueryHandler implements QueryHandler
{
    public function __construct(private InternalTransferService $service)
    {
    }

    public function handle(InternalTransferConfirmationQuery|Query $query): array
    {
        /** @var InternalTransferConfirmationQuery $query */
        return $this->service->confirmed(
            $query->student,
            $query->assignment,
            $query->operation,
            $query->action,
            $query->request,
            $query->reason,
            $query->revision,
            $query->token,
        );
    }
}
