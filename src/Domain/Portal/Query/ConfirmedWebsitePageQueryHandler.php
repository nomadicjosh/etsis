<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\PagePublicationService;

final readonly class ConfirmedWebsitePageQueryHandler implements QueryHandler
{
    public function __construct(
        private PagePublicationService $pages,
    ) {
    }

    public function handle(ConfirmedWebsitePageQuery|Query $query): array
    {
        /** @var ConfirmedWebsitePageQuery $query */
        return $this->pages->confirmed(
            $query->page,
            $query->operation,
            $query->action,
            $query->revision,
            $query->window,
            $query->note,
            $query->token,
        );
    }
}
