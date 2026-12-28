<?php

declare(strict_types=1);

namespace Domain\Shared\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Shared\Service\InstitutionIdentity;

final readonly class InstitutionNameQueryHandler implements QueryHandler
{
    public function __construct(private InstitutionIdentity $institution)
    {
    }

    public function handle(InstitutionNameQuery|Query $query): ?string
    {
        return $this->institution->name();
    }
}
