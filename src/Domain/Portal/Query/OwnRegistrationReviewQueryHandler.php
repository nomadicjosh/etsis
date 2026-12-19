<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\CampusService;

final readonly class OwnRegistrationReviewQueryHandler implements QueryHandler
{
    public function __construct(
        private CampusService $campus,
    ) {
    }

    public function handle(OwnRegistrationReviewQuery|Query $query): array
    {
        /** @var OwnRegistrationReviewQuery $query */
        return $this->campus->reviewRegistration(
            $query->student,
            $query->section,
            $query->creditsMilli,
            $query->basis,
            $query->assignment,
        );
    }
}
