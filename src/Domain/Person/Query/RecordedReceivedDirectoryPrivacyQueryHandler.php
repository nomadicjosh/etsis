<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Person\Service\ReceivedDirectoryPrivacyService;

final readonly class RecordedReceivedDirectoryPrivacyQueryHandler implements QueryHandler
{
    public function __construct(
        private ReceivedDirectoryPrivacyService $service,
    ) {
    }

    public function handle(RecordedReceivedDirectoryPrivacyQuery|Query $query): array
    {
        /** @var RecordedReceivedDirectoryPrivacyQuery $query */
        return $this->service->confirmed($query->student, $query->request, $query->reviewToken);
    }
}
