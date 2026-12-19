<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionDocumentService;

final readonly class AdmissionDocumentPurgeReviewQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionDocumentService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AdmissionDocumentPurgeReviewQuery|Query $query): array
    {
        /** @var AdmissionDocumentPurgeReviewQuery $m */
        $m = $query;
        return $this->service->reviewPurge($m->application, $m->document, $m->version, $m->reason);
    }
}
