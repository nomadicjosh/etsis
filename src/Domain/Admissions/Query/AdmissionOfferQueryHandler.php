<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionOfferService;

final readonly class AdmissionOfferQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionOfferService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(AdmissionOfferQuery|Query $query): array
    {
        /** @var AdmissionOfferQuery $query */
        $q = $query;
        return $this->service->current($q->application, $q->mine);
    }
}
