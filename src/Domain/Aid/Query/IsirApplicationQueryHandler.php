<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\IsirService;

/** The service authorizes, locks, verifies and audits. */
final readonly class IsirApplicationQueryHandler implements QueryHandler
{
    public function __construct(private IsirService $isir)
    {
    }

    /** @return array<string, mixed> */
    public function handle(IsirApplicationQuery|Query $query): array
    {
        /** @var IsirApplicationQuery $query */
        return $this->isir->show($query->id);
    }
}
