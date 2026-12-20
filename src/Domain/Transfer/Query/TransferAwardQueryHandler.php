<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transfer\Service\TransferAwardService;

final readonly class TransferAwardQueryHandler implements QueryHandler
{
    public function __construct(private TransferAwardService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(TransferAwardQuery|Query $query): array
    {
        /** @var TransferAwardQuery $query */
        return $this->service->view($query->student, $query->award);
    }
}
