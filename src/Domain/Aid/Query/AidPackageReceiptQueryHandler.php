<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\AidService;

final readonly class AidPackageReceiptQueryHandler implements QueryHandler
{
    public function __construct(private AidService $service)
    {
    }

    public function handle(AidPackageReceiptQuery|Query $query): ?array
    {
        /** @var AidPackageReceiptQuery $q */
        $q = $query;
        return $this->service->packageReceipt($q->account, $q->operation, $q->mode, $q->compare);
    }
}
