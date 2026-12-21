<?php

declare(strict_types=1);

namespace Domain\User\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\User\Service\InstitutionalBindingService;

/** The service authorizes the reader and takes its locks. */
final readonly class InstitutionalBindingContextQueryHandler implements QueryHandler
{
    public function __construct(private InstitutionalBindingService $bindings)
    {
    }

    public function handle(InstitutionalBindingContextQuery|Query $query): array
    {
        /** @var InstitutionalBindingContextQuery $m */
        $m = $query;
        return $this->bindings->context(
            $m->person,
        );
    }
}
