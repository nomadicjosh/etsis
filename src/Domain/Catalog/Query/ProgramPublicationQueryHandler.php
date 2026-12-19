<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Catalog\Service\ProgramPublicationService;

/** Repeats the publish proof and replay checks and records nothing. */
final readonly class ProgramPublicationQueryHandler implements QueryHandler
{
    public function __construct(
        private ProgramPublicationService $programs,
    ) {
    }

    public function handle(ProgramPublicationQuery|Query $query): array
    {
        /** @var ProgramPublicationQuery $query */
        return $this->programs->publication($query->program, $query->token);
    }
}
