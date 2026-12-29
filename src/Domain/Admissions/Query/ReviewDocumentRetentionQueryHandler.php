<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\DocumentRetentionReview;

/** The service authorizes the reader. */
final readonly class ReviewDocumentRetentionQueryHandler implements QueryHandler
{
    public function __construct(private DocumentRetentionReview $retention)
    {
    }

    public function handle(ReviewDocumentRetentionQuery|Query $query): array
    {
        /** @var ReviewDocumentRetentionQuery $q */
        $q = $query;
        return $this->retention->review($q->queue, $q->version, $q->action, $q->reason, $q->years);
    }
}
