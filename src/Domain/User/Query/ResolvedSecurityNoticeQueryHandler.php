<?php

declare(strict_types=1);

namespace Domain\User\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\User\Service\AccountSecurityNoticeReview;

/** The service authorizes the reader and matches the original decision. */
final readonly class ResolvedSecurityNoticeQueryHandler implements QueryHandler
{
    public function __construct(private AccountSecurityNoticeReview $review)
    {
    }

    public function handle(ResolvedSecurityNoticeQuery|Query $query): array
    {
        /** @var ResolvedSecurityNoticeQuery $q */
        $q = $query;
        return $this->review->resolved($q->notice, $q->version, $q->action, $q->reason, $q->operation);
    }
}
