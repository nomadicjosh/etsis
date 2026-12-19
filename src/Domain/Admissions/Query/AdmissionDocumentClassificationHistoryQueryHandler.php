<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionRetentionService;

final readonly class AdmissionDocumentClassificationHistoryQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionRetentionService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AdmissionDocumentClassificationHistoryQuery|Query $query): array
    {
        /** @var AdmissionDocumentClassificationHistoryQuery $m */
        $m = $query;
        return $this->service->history($m->application, $m->document, $m->before);
    }
}
