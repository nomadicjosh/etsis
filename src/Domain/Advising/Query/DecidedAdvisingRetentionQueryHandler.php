<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Advising\Service\AdvisingRetention;

/** The service authorizes the reader. */
final readonly class DecidedAdvisingRetentionQueryHandler implements QueryHandler
{
    public function __construct(private AdvisingRetention $retention)
    {
    }

    public function handle(DecidedAdvisingRetentionQuery|Query $query): array
    {
        /** @var DecidedAdvisingRetentionQuery $q */
        $q = $query;
        return $this->retention->resolved($q->queue, $q->version, $q->action, $q->reason, $q->operation, $q->years);
    }
}
