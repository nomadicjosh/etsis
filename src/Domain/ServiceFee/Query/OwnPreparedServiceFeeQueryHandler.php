<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Repository\CampusRepository;
use Domain\ServiceFee\Service\ServiceFeeService;
use Domain\Shared\Security\StudentAccess;

final readonly class OwnPreparedServiceFeeQueryHandler implements QueryHandler
{
    public function __construct(
        private ServiceFeeService $service,
        private CampusRepository $campus,
        private StudentAccess $access,
    ) {
    }

    public function handle(OwnPreparedServiceFeeQuery|Query $query): array
    {
        /** @var OwnPreparedServiceFeeQuery $query */
        return $this->service->prepared(
            $this->campus->personForUser($this->access->authenticatedUserId()),
            $query->purpose,
            $query->target,
            "owner",
        );
    }
}
