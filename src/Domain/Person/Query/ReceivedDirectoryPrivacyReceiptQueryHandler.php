<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Person\Service\ReceivedDirectoryPrivacyService;

final readonly class ReceivedDirectoryPrivacyReceiptQueryHandler implements QueryHandler
{
    public function __construct(
        private ReceivedDirectoryPrivacyService $service,
    ) {
    }

    public function handle(ReceivedDirectoryPrivacyReceiptQuery|Query $query): array
    {
        /** @var ReceivedDirectoryPrivacyReceiptQuery $query */
        return $this->service->decisionReceipt($query->student, $query->reference);
    }
}
