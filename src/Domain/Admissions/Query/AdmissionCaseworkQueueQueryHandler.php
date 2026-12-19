<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionCaseworkService;

final readonly class AdmissionCaseworkQueueQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionCaseworkService $casework)
    {
    }

    /** @return array<string,mixed> */
    public function handle(AdmissionCaseworkQueueQuery|Query $query): array
    {
        /** @var AdmissionCaseworkQueueQuery $query */
        return $this->casework->queue($query->scope, $query->dueOnly, $query->after);
    }
}
