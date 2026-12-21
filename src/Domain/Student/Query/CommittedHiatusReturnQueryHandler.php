<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\HiatusReturnService;

/** The service authorizes, locks, verifies and audits. */
final readonly class CommittedHiatusReturnQueryHandler implements QueryHandler
{
    public function __construct(private HiatusReturnService $returns)
    {
    }

    public function handle(CommittedHiatusReturnQuery|Query $query): array
    {
        /** @var CommittedHiatusReturnQuery $query */
        return $this->returns->committed($query->student, $query->hiatus, $query->operation);
    }
}
