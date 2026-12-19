<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\RegistrationWindowService;

final readonly class RegistrationWindowPublicationQueryHandler implements QueryHandler
{
    public function __construct(
        private RegistrationWindowService $windows,
    ) {
    }

    public function handle(RegistrationWindowPublicationQuery|Query $query): array
    {
        /** @var RegistrationWindowPublicationQuery $query */
        return $this->windows->published($query->term, $query->reviewToken);
    }
}
