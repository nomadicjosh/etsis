<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\CampusService;

final readonly class OwnRegistrationPlanReceiptQueryHandler implements QueryHandler
{
    public function __construct(
        private CampusService $campus,
    ) {
    }

    public function handle(OwnRegistrationPlanReceiptQuery|Query $query): array
    {
        /** @var OwnRegistrationPlanReceiptQuery $query */
        return $this->campus->scheduleReceipt($query->student, $query->operation);
    }
}
