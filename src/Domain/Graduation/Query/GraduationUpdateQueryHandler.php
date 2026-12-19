<?php

declare(strict_types=1);

namespace Domain\Graduation\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Graduation\Service\GraduationUpdatesService;

/** The service authorizes the owner and verifies the notice against its graduation case. */
final readonly class GraduationUpdateQueryHandler implements QueryHandler
{
    public function __construct(private GraduationUpdatesService $updates)
    {
    }

    public function handle(GraduationUpdateQuery|Query $query): array
    {
        /** @var GraduationUpdateQuery $query */
        return $this->updates->detail($query->notice);
    }
}
