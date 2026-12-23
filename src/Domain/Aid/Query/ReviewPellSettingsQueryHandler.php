<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\PellInstitutionSettingsService;

final readonly class ReviewPellSettingsQueryHandler implements QueryHandler
{
    public function __construct(private PellInstitutionSettingsService $service)
    {
    }

    public function handle(ReviewPellSettingsQuery|Query $query): array
    {
        /** @var ReviewPellSettingsQuery $q */
        $q = $query;
        return $this->service->review($q->year, $q->version, $q->input, $q->reason);
    }
}
