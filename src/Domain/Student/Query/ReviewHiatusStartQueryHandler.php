<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\HiatusWorkflowService;

/** The service authorizes, locks, verifies and audits. */
final readonly class ReviewHiatusStartQueryHandler implements QueryHandler
{
    public function __construct(private HiatusWorkflowService $workflow)
    {
    }

    public function handle(ReviewHiatusStartQuery|Query $query): array
    {
        /** @var ReviewHiatusStartQuery $query */
        return $this->workflow->review($query->student, $query->code, $query->dates);
    }
}
