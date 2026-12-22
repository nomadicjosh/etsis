<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\CampusContentService;

final readonly class ConfirmedCampusContentQueryHandler implements QueryHandler
{
    public function __construct(
        private CampusContentService $content,
    ) {
    }

    public function handle(ConfirmedCampusContentQuery|Query $query): array
    {
        /** @var ConfirmedCampusContentQuery $query */
        return $this->content->confirmed(
            $query->id,
            $query->operation,
            $query->action,
            $query->revision,
            $query->window,
            $query->note,
            $query->token,
        );
    }
}
