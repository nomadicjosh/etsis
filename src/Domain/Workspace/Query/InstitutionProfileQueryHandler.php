<?php

declare(strict_types=1);

namespace Domain\Workspace\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Workspace\Service\InstitutionProfileService;

/** The service authorizes the reader. */
final readonly class InstitutionProfileQueryHandler implements QueryHandler
{
    public function __construct(private InstitutionProfileService $profiles)
    {
    }

    public function handle(InstitutionProfileQuery|Query $query): array
    {
        return $this->profiles->view();
    }
}
