<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Advising\Service\AdvisingRetention;

/** The service authorizes the reader. */
final readonly class AdvisingRetentionQueryHandler implements QueryHandler
{
    public function __construct(private AdvisingRetention $retention)
    {
    }

    public function handle(AdvisingRetentionQuery|Query $query): array
    {
        /** @var AdvisingRetentionQuery $q */
        $q = $query;
        return $this->retention->page($q->after);
    }
}
