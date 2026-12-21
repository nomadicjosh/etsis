<?php

declare(strict_types=1);

namespace Domain\Graduation\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Graduation\Service\GraduationService;

/** The service authorizes the read and records nothing beyond its audit. */
final readonly class GraduationDecisionReviewQueryHandler implements QueryHandler
{
    public function __construct(private GraduationService $graduation)
    {
    }

    public function handle(GraduationDecisionReviewQuery|Query $query): array
    {
        /** @var GraduationDecisionReviewQuery $query */
        return $this->graduation->review($query->student, $query->pursuit, $query->action, $query->request, $query->reason);
    }
}
