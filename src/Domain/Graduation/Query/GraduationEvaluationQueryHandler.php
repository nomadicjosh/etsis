<?php

declare(strict_types=1);

namespace Domain\Graduation\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Graduation\Service\GraduationService;

/** The service authorizes the read and records nothing beyond its audit. */
final readonly class GraduationEvaluationQueryHandler implements QueryHandler
{
    public function __construct(private GraduationService $graduation)
    {
    }

    public function handle(GraduationEvaluationQuery|Query $query): array
    {
        /** @var GraduationEvaluationQuery $query */
        return $this->graduation->evaluation($query->student, $query->pursuit, $query->version, $query->channel);
    }
}
