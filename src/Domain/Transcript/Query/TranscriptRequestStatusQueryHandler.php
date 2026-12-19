<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transcript\Service\TranscriptUpdatesService;

/** The service authorizes the owner and reads the request's current status. */
final readonly class TranscriptRequestStatusQueryHandler implements QueryHandler
{
    public function __construct(private TranscriptUpdatesService $updates)
    {
    }

    public function handle(TranscriptRequestStatusQuery|Query $query): array
    {
        /** @var TranscriptRequestStatusQuery $query */
        return $this->updates->ownerRequestStatus($query->request);
    }
}
