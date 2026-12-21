<?php

declare(strict_types=1);

namespace Domain\User\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\User\Service\InstitutionalBindingService;

/** The service authorizes the reader and takes its locks. */
final readonly class ReviewInstitutionalBindingQueryHandler implements QueryHandler
{
    public function __construct(private InstitutionalBindingService $bindings)
    {
    }

    public function handle(ReviewInstitutionalBindingQuery|Query $query): array
    {
        /** @var ReviewInstitutionalBindingQuery $m */
        $m = $query;
        return $this->bindings->review(
            $m->person,
            $m->version,
            $m->input,
            $m->reason,
        );
    }
}
