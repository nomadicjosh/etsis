<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Catalog\Service\CatalogEditor;

final readonly class ContinuingEducationSettingsQueryHandler implements QueryHandler
{
    public function __construct(private CatalogEditor $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(ContinuingEducationSettingsQuery|Query $query): array
    {
        /** @var ContinuingEducationSettingsQuery $q */
        $q = $query;
        return $this->service->continuingEducationSettings($q->kind, $q->record);
    }
}
