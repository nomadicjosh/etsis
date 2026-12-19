<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionDocumentService;

final readonly class AdmissionDocumentUploadReceiptQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionDocumentService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AdmissionDocumentUploadReceiptQuery|Query $query): array
    {
        /** @var AdmissionDocumentUploadReceiptQuery $m */
        $m = $query;
        return $this->service->uploadReceipt($m->application, $m->upload, $m->staff);
    }
}
