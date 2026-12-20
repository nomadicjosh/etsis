<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transfer\Service\TransferAwardService;

final readonly class TransferAwardChangePreviewQueryHandler implements QueryHandler
{
    public function __construct(private TransferAwardService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(TransferAwardChangePreviewQuery|Query $query): array
    {
        /** @var TransferAwardChangePreviewQuery $query */
        return $this->service->preview($query->student, $query->award, $query->change);
    }
}
