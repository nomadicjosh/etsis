<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\TermCensusService;

final readonly class CensusTermsQueryHandler implements QueryHandler
{
    public function __construct(private TermCensusService $census)
    {
    }

    public function handle(CensusTermsQuery|Query $query): array
    {
        /** @var CensusTermsQuery $query */
        return $this->census->terms($query->search, $query->offset);
    }
}
