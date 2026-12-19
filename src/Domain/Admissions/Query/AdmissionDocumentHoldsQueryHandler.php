<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionDocumentHoldService;

final readonly class AdmissionDocumentHoldsQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionDocumentHoldService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AdmissionDocumentHoldsQuery|Query $query): array
    {
        /** @var AdmissionDocumentHoldsQuery $m */
        $m = $query;
        return $this->service->listing($m->application, $m->before);
    }
}
