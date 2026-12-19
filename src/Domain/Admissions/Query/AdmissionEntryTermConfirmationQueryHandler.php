<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionDeferralService;

final readonly class AdmissionEntryTermConfirmationQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionDeferralService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(AdmissionEntryTermConfirmationQuery|Query $query): array
    {
        /** @var AdmissionEntryTermConfirmationQuery $query */
        $q = $query;
        return $this->service->confirmation($q->application, $q->reviewToken);
    }
}
