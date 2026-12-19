<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\RegistrationWindowService;

final readonly class RegistrationWindowQueryHandler implements QueryHandler
{
    public function __construct(
        private RegistrationWindowService $windows,
    ) {
    }

    public function handle(RegistrationWindowQuery|Query $query): array
    {
        /** @var RegistrationWindowQuery $query */
        return $this->windows->show($query->term);
    }
}
