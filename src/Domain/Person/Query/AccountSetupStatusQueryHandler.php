<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Person\Service\AccountSetupService;

final readonly class AccountSetupStatusQueryHandler implements QueryHandler
{
    public function __construct(
        private AccountSetupService $setups,
    ) {
    }

    public function handle(AccountSetupStatusQuery|Query $query): array
    {
        /** @var AccountSetupStatusQuery $query */
        return $this->setups->status($query->person);
    }
}
