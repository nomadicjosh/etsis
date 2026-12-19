<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Person\Service\PersonAddressService;

final readonly class PersonAddressesQueryHandler implements QueryHandler
{
    public function __construct(
        private PersonAddressService $addresses,
    ) {
    }

    public function handle(PersonAddressesQuery|Query $query): array
    {
        /** @var PersonAddressesQuery $query */
        return $this->addresses->view($query->person, $query->staff);
    }
}
