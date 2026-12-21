<?php

declare(strict_types=1);

namespace Domain\Graduation\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Graduation\Service\GraduationService;

/** The service authorizes the read and records nothing beyond its audit. */
final readonly class ConfirmedGraduationGroupQueryHandler implements QueryHandler
{
    public function __construct(private GraduationService $graduation)
    {
    }

    public function handle(ConfirmedGraduationGroupQuery|Query $query): array
    {
        /** @var ConfirmedGraduationGroupQuery $query */
        return $this->graduation->confirmedGroup($query->reviews);
    }
}
