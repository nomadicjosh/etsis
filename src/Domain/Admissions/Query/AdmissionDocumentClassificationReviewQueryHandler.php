<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionRetentionService;

final readonly class AdmissionDocumentClassificationReviewQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionRetentionService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AdmissionDocumentClassificationReviewQuery|Query $query): array
    {
        /** @var AdmissionDocumentClassificationReviewQuery $m */
        $m = $query;
        return $this->service->reviewClassification(
            $m->application,
            $m->document,
            $m->version,
            $m->category,
            $m->reason,
        );
    }
}
