<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellInstitutionSettingsService;

final readonly class PellSettingsQueryHandler implements QueryHandler
{
    public function __construct(private PellInstitutionSettingsService $service)
    {
    }

    public function handle(PellSettingsQuery|Query $query): array
    {
        /** @var PellSettingsQuery $q */
        $q = $query;
        return $this->service->show($q->year, $q->version, $q->before);
    }
}
