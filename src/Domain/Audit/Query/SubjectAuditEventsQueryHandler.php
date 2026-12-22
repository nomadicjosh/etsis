<?php

declare(strict_types=1);

namespace Domain\Audit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Audit\Service\AuditService;

final readonly class SubjectAuditEventsQueryHandler implements QueryHandler
{
    public function __construct(
        private AuditService $audit,
    ) {
    }

    public function handle(SubjectAuditEventsQuery|Query $query): array
    {
        /** @var SubjectAuditEventsQuery $query */
        return $this->audit->forSubject($query->id);
    }
}
