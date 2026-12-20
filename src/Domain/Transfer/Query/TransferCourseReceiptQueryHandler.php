<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transfer\Service\TransferCourseService;

final readonly class TransferCourseReceiptQueryHandler implements QueryHandler
{
    public function __construct(private TransferCourseService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(TransferCourseReceiptQuery|Query $query): array
    {
        /** @var TransferCourseReceiptQuery $query */
        return $this->service->committed($query->student, $query->award, $query->token);
    }
}
