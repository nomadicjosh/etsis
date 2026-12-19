<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Catalog\Service\CatalogEditor;

final readonly class CatalogRecordQueryHandler implements QueryHandler
{
    public function __construct(
        private CatalogEditor $editor,
    ) {
    }

    public function handle(CatalogRecordQuery|Query $query): array
    {
        /** @var CatalogRecordQuery $query */
        return $this->editor->view($query->kind, $query->id);
    }
}
