<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionDocumentHoldService;

final readonly class AdmissionDocumentHoldReviewQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionDocumentHoldService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AdmissionDocumentHoldReviewQuery|Query $query): array
    {
        /** @var AdmissionDocumentHoldReviewQuery $m */
        $m = $query;
        return $this->service->review($m->application, $m->scope, $m->action, $m->revision, $m->reason);
    }
}
