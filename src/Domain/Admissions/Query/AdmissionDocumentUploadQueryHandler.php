<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionDocumentService;

final readonly class AdmissionDocumentUploadQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionDocumentService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AdmissionDocumentUploadQuery|Query $query): array
    {
        /** @var AdmissionDocumentUploadQuery $m */
        $m = $query;
        return $this->service->uploaded($m->application, $m->upload, $m->staff);
    }
}
