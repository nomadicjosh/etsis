<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionDocumentHoldService;

final readonly class AdmissionDocumentHoldConfirmationQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionDocumentHoldService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AdmissionDocumentHoldConfirmationQuery|Query $query): array
    {
        /** @var AdmissionDocumentHoldConfirmationQuery $m */
        $m = $query;
        return $this->service->confirmation(
            $m->application,
            $m->operation,
            $m->scope,
            $m->action,
            $m->revision,
            $m->reason,
            $m->token,
        );
    }
}
