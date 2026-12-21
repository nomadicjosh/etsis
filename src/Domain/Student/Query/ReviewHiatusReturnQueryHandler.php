<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\HiatusReturnService;

/** The service authorizes, locks, verifies and audits. */
final readonly class ReviewHiatusReturnQueryHandler implements QueryHandler
{
    public function __construct(private HiatusReturnService $returns)
    {
    }

    public function handle(ReviewHiatusReturnQuery|Query $query): array
    {
        /** @var ReviewHiatusReturnQuery $query */
        return $this->returns->review($query->student, $query->hiatus, $query->returnOn);
    }
}
