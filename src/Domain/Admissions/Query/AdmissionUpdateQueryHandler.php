<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionUpdatesService;

/** The service authorizes the owner and rereads the notice to detect concurrent changes. */
final readonly class AdmissionUpdateQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionUpdatesService $updates)
    {
    }

    public function handle(AdmissionUpdateQuery|Query $query): array
    {
        /** @var AdmissionUpdateQuery $query */
        return $this->updates->detail($query->notice);
    }
}
