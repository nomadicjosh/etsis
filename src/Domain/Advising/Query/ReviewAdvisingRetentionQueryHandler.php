<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Advising\Service\AdvisingRetention;

/** The service authorizes the reader. */
final readonly class ReviewAdvisingRetentionQueryHandler implements QueryHandler
{
    public function __construct(private AdvisingRetention $retention)
    {
    }

    public function handle(ReviewAdvisingRetentionQuery|Query $query): array
    {
        /** @var ReviewAdvisingRetentionQuery $q */
        $q = $query;
        return $this->retention->review($q->queue, $q->version, $q->action, $q->reason, $q->years);
    }
}
