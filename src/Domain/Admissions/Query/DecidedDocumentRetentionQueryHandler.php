<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\DocumentRetentionReview;

/** The service authorizes the reader. */
final readonly class DecidedDocumentRetentionQueryHandler implements QueryHandler
{
    public function __construct(private DocumentRetentionReview $retention)
    {
    }

    public function handle(DecidedDocumentRetentionQuery|Query $query): array
    {
        /** @var DecidedDocumentRetentionQuery $q */
        $q = $query;
        return $this->retention->resolved($q->queue, $q->version, $q->action, $q->reason, $q->operation, $q->years);
    }
}
