<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Catalog\Service\CatalogEditor;

final readonly class CreditSettingsQueryHandler implements QueryHandler
{
    public function __construct(private CatalogEditor $editor)
    {
    }

    /** @return array<string,mixed> */
    public function handle(CreditSettingsQuery|Query $query): array
    {
        /** @var CreditSettingsQuery $query */
        return $this->editor->creditSettings($query->kind, $query->id);
    }
}
