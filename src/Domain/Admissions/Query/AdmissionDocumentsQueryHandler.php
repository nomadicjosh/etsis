<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionDocumentService;

final readonly class AdmissionDocumentsQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionDocumentService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AdmissionDocumentsQuery|Query $query): array
    {
        /** @var AdmissionDocumentsQuery $m */
        $m = $query;
        return $this->service->listing($m->application, $m->staff);
    }
}
