<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\RegistrationUpdatesService;

/** The service authorizes the owner and verifies the notice against its waitlist outcome. */
final readonly class RegistrationUpdateQueryHandler implements QueryHandler
{
    public function __construct(private RegistrationUpdatesService $updates)
    {
    }

    public function handle(RegistrationUpdateQuery|Query $query): array
    {
        /** @var RegistrationUpdateQuery $query */
        return $this->updates->notice($query->notice);
    }
}
