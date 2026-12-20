<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transfer\Service\TransferService;

final readonly class AwardedTransferCreditQueryHandler implements QueryHandler
{
    public function __construct(private TransferService $service)
    {
    }

    public function handle(AwardedTransferCreditQuery|Query $query): EntityId
    {
        /** @var AwardedTransferCreditQuery $query */
        return $this->service->awarded($query->request);
    }
}
