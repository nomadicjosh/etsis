<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionDocumentHoldService;

final readonly class AdmissionDocumentHoldReceiptQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionDocumentHoldService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AdmissionDocumentHoldReceiptQuery|Query $query): array
    {
        /** @var AdmissionDocumentHoldReceiptQuery $m */
        $m = $query;
        return $this->service->receipt($m->application, $m->operation, $m->compare);
    }
}
