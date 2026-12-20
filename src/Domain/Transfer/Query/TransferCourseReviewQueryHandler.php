<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transfer\Service\TransferCourseService;

final readonly class TransferCourseReviewQueryHandler implements QueryHandler
{
    public function __construct(private TransferCourseService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(TransferCourseReviewQuery|Query $query): array
    {
        /** @var TransferCourseReviewQuery $query */
        return $this->service->review(
            $query->student,
            $query->award,
            $query->courseVersion,
            $query->version,
            $query->effectiveOn,
            $query->reason,
            $query->course,
        );
    }
}
