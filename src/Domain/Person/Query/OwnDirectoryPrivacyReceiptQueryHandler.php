<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Person\Service\DirectoryPrivacyService;

final readonly class OwnDirectoryPrivacyReceiptQueryHandler implements QueryHandler
{
    public function __construct(
        private DirectoryPrivacyService $service,
    ) {
    }

    public function handle(OwnDirectoryPrivacyReceiptQuery|Query $query): array
    {
        /** @var OwnDirectoryPrivacyReceiptQuery $query */
        return $this->service->decisionReceipt($query->reference);
    }
}
