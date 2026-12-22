<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\AidService;

final readonly class AidPublicationReceiptQueryHandler implements QueryHandler
{
    public function __construct(private AidService $service)
    {
    }

    public function handle(AidPublicationReceiptQuery|Query $query): ?array
    {
        /** @var AidPublicationReceiptQuery $q */
        $q = $query;
        return $this->service->publicationReceipt($q->operation);
    }
}
