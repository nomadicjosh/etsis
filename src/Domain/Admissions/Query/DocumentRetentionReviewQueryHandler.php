<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\DocumentRetentionReview;

/** The service authorizes the reader and audits the read. */
final readonly class DocumentRetentionReviewQueryHandler implements QueryHandler
{
    public function __construct(private DocumentRetentionReview $retention)
    {
    }

    public function handle(DocumentRetentionReviewQuery|Query $query): array
    {
        /** @var DocumentRetentionReviewQuery $q */
        $q = $query;
        return $this->retention->page($q->after);
    }
}
