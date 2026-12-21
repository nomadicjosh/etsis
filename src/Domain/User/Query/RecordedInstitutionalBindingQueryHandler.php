<?php

declare(strict_types=1);

namespace Domain\User\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\User\Service\InstitutionalBindingService;

/** The service authorizes the reader and takes its locks. */
final readonly class RecordedInstitutionalBindingQueryHandler implements QueryHandler
{
    public function __construct(private InstitutionalBindingService $bindings)
    {
    }

    public function handle(RecordedInstitutionalBindingQuery|Query $query): array
    {
        /** @var RecordedInstitutionalBindingQuery $m */
        $m = $query;
        return $this->bindings->confirmed(
            $m->person,
            $m->version,
            $m->input,
            $m->reason,
            $m->operation,
            $m->token,
        );
    }
}
