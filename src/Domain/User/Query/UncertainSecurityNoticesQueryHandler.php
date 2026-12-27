<?php

declare(strict_types=1);

namespace Domain\User\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\User\Service\AccountSecurityNoticeReview;

/** The service authorizes the reader. */
final readonly class UncertainSecurityNoticesQueryHandler implements QueryHandler
{
    public function __construct(private AccountSecurityNoticeReview $review)
    {
    }

    public function handle(UncertainSecurityNoticesQuery|Query $query): array
    {
        /** @var UncertainSecurityNoticesQuery $q */
        $q = $query;
        return $this->review->page($q->after);
    }
}
