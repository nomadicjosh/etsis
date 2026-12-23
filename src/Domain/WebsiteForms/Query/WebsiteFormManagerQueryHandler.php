<?php

declare(strict_types=1);

namespace Domain\WebsiteForms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Shared\Security\StudentAccess;

final readonly class WebsiteFormManagerQueryHandler implements QueryHandler
{
    public function __construct(
        private StudentAccess $access,
    ) {
    }

    public function handle(WebsiteFormManagerQuery|Query $query): string
    {
        /** @var WebsiteFormManagerQuery $query */
        return $this->access->requirePermission('vihzhuo:manage')->value;
    }
}
