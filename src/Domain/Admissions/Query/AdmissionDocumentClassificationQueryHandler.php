<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionRetentionService;

final readonly class AdmissionDocumentClassificationQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionRetentionService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AdmissionDocumentClassificationQuery|Query $query): array
    {
        /** @var AdmissionDocumentClassificationQuery $m */
        $m = $query;
        return $this->service->classification(
            $m->application,
            $m->document,
            $m->operation,
            $m->version,
            $m->category,
            $m->reason,
            $m->revision,
            $m->token,
        );
    }
}
