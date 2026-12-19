<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Advising\Service\AdvisingUpdatesService;

/** The service authorizes the owner and rereads the page to detect concurrent changes. */
final readonly class AdvisingUpdatesQueryHandler implements QueryHandler
{
    public function __construct(private AdvisingUpdatesService $updates)
    {
    }

    public function handle(AdvisingUpdatesQuery|Query $query): array
    {
        /** @var AdvisingUpdatesQuery $query */
        return $this->updates->page($query->unreadOnly, $query->afterAt, $query->after);
    }
}
