<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\HiatusReturnService;

/** The service authorizes, locks, verifies and audits. */
final readonly class HiatusReturnQueryHandler implements QueryHandler
{
    public function __construct(private HiatusReturnService $returns)
    {
    }

    public function handle(HiatusReturnQuery|Query $query): array
    {
        /** @var HiatusReturnQuery $query */
        return $this->returns->saved($query->student, $query->hiatus, $query->operation);
    }
}
