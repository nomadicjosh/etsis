<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionUpdatesService;

/** The service authorizes the owner and checks the page belongs to the same person. */
final readonly class AdmissionUpdatesQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionUpdatesService $updates)
    {
    }

    public function handle(AdmissionUpdatesQuery|Query $query): array
    {
        /** @var AdmissionUpdatesQuery $query */
        return $this->updates->page($query->unreadOnly, $query->afterAt, $query->after);
    }
}
