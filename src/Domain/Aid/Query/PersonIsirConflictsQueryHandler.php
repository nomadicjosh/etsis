<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\IsirService;

/** The service authorizes, locks, verifies and audits. */
final readonly class PersonIsirConflictsQueryHandler implements QueryHandler
{
    public function __construct(private IsirService $isir)
    {
    }

    /** @return array<string, mixed> */
    public function handle(PersonIsirConflictsQuery|Query $query): array
    {
        /** @var PersonIsirConflictsQuery $query */
        return $this->isir->personConflicts($query->person, $query->after);
    }
}
