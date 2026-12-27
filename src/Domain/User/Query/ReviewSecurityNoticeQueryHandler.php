<?php

declare(strict_types=1);

namespace Domain\User\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\User\Service\AccountSecurityNoticeReview;

/** The service authorizes, checks the current notice and audits the review. */
final readonly class ReviewSecurityNoticeQueryHandler implements QueryHandler
{
    public function __construct(private AccountSecurityNoticeReview $review)
    {
    }

    public function handle(ReviewSecurityNoticeQuery|Query $query): array
    {
        /** @var ReviewSecurityNoticeQuery $q */
        $q = $query;
        return $this->review->review($q->notice, $q->version, $q->action, $q->reason);
    }
}
