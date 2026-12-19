<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionDocumentService;

final readonly class AdmissionDocumentContentQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionDocumentService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AdmissionDocumentContentQuery|Query $query): array
    {
        /** @var AdmissionDocumentContentQuery $m */
        $m = $query;
        return $this->service->download($m->application, $m->document, $m->staff);
    }
}
