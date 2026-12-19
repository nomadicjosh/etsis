<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\CampusService;

final readonly class OwnRegistrationReceiptQueryHandler implements QueryHandler
{
    public function __construct(
        private CampusService $campus,
    ) {
    }

    public function handle(OwnRegistrationReceiptQuery|Query $query): array
    {
        /** @var OwnRegistrationReceiptQuery $query */
        return $this->campus->registrationReceipt($query->student, $query->operation);
    }
}
