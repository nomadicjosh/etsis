<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Person\Service\PersonHistoryReview;

final readonly class PersonHistoryPageQueryHandler implements QueryHandler
{
    public function __construct(
        private PersonHistoryReview $history,
    ) {
    }

    public function handle(PersonHistoryPageQuery|Query $query): array
    {
        /** @var PersonHistoryPageQuery $query */
        return $this->history->page($query->person, $query->after, $query->throughVersion);
    }
}
