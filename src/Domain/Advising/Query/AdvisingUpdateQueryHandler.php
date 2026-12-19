<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Advising\Service\AdvisingUpdatesService;

/** The service authorizes the owner and verifies the notice against its check-in receipt. */
final readonly class AdvisingUpdateQueryHandler implements QueryHandler
{
    public function __construct(private AdvisingUpdatesService $updates)
    {
    }

    public function handle(AdvisingUpdateQuery|Query $query): array
    {
        /** @var AdvisingUpdateQuery $query */
        return $this->updates->notice($query->notice);
    }
}
