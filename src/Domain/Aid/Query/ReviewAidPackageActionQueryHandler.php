<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\AidService;

final readonly class ReviewAidPackageActionQueryHandler implements QueryHandler
{
    public function __construct(private AidService $service)
    {
    }

    public function handle(ReviewAidPackageActionQuery|Query $query): array
    {
        /** @var ReviewAidPackageActionQuery $q */
        $q = $query;
        return $this->service->reviewAction(
            $q->id,
            $q->version,
            $q->action,
            $q->reason,
            $q->mode,
            $q->reference,
            $q->eligible,
        );
    }
}
