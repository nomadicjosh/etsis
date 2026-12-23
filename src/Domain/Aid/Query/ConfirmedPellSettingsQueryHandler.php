<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellInstitutionSettingsService;

final readonly class ConfirmedPellSettingsQueryHandler implements QueryHandler
{
    public function __construct(private PellInstitutionSettingsService $service)
    {
    }

    public function handle(ConfirmedPellSettingsQuery|Query $query): array
    {
        /** @var ConfirmedPellSettingsQuery $q */
        $q = $query;
        return $this->service->confirmed(
            $q->year,
            $q->version,
            $q->input,
            $q->reason,
            $q->operation,
            $q->token,
        );
    }
}
