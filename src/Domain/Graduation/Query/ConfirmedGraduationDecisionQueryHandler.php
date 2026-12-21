<?php

declare(strict_types=1);

namespace Domain\Graduation\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Graduation\Service\GraduationService;

/** The service authorizes the read and records nothing beyond its audit. */
final readonly class ConfirmedGraduationDecisionQueryHandler implements QueryHandler
{
    public function __construct(private GraduationService $graduation)
    {
    }

    public function handle(ConfirmedGraduationDecisionQuery|Query $query): array
    {
        /** @var ConfirmedGraduationDecisionQuery $query */
        return $this->graduation->confirmed(
            $query->student,
            $query->pursuit,
            $query->operation,
            $query->action,
            $query->request,
            $query->revision,
            $query->reason,
            $query->token,
        );
    }
}
