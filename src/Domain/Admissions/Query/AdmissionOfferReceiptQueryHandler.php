<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionOfferService;

final readonly class AdmissionOfferReceiptQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionOfferService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(AdmissionOfferReceiptQuery|Query $query): array
    {
        /** @var AdmissionOfferReceiptQuery $query */
        $q = $query;
        return $this->service->receipt($q->application, $q->operation, $q->mine, $q->compare);
    }
}
