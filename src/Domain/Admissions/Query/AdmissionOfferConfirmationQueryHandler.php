<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionOfferService;

final readonly class AdmissionOfferConfirmationQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionOfferService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(AdmissionOfferConfirmationQuery|Query $query): array
    {
        /** @var AdmissionOfferConfirmationQuery $query */
        $q = $query;
        return $this->service->confirmation($q->application, $q->reviewToken, $q->mine);
    }
}
