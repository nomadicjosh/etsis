<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Person\Service\ReceivedDirectoryPrivacyService;

final readonly class ReviewReceivedDirectoryPrivacyQueryHandler implements QueryHandler
{
    public function __construct(
        private ReceivedDirectoryPrivacyService $service,
    ) {
    }

    public function handle(ReviewReceivedDirectoryPrivacyQuery|Query $query): array
    {
        /** @var ReviewReceivedDirectoryPrivacyQuery $query */
        return $this->service->review($query->student, $query->request);
    }
}
