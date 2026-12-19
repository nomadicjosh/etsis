<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\CampusService;

final readonly class OwnCourseDropReceiptQueryHandler implements QueryHandler
{
    public function __construct(
        private CampusService $campus,
    ) {
    }

    public function handle(OwnCourseDropReceiptQuery|Query $query): array
    {
        /** @var OwnCourseDropReceiptQuery $query */
        return $this->campus->dropReceipt($query->operation);
    }
}
