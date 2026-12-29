<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\TermCensusService;

final readonly class TermCensusQueryHandler implements QueryHandler
{
    public function __construct(private TermCensusService $census)
    {
    }

    public function handle(TermCensusQuery|Query $query): array
    {
        /** @var TermCensusQuery $query */
        return $this->census->view($query->term, $query->offset);
    }
}
