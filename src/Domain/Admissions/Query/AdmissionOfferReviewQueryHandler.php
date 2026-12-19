<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionOfferService;

final readonly class AdmissionOfferReviewQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionOfferService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(AdmissionOfferReviewQuery|Query $query): array
    {
        /** @var AdmissionOfferReviewQuery $query */
        $q = $query;
        return $this->service->review($q->application, $q->input, $q->mine);
    }
}
