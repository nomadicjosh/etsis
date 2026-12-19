<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transcript\Service\TranscriptUpdatesService;

/** The service authorizes the owner and rereads the page to detect concurrent changes. */
final readonly class TranscriptUpdatesQueryHandler implements QueryHandler
{
    public function __construct(private TranscriptUpdatesService $updates)
    {
    }

    public function handle(TranscriptUpdatesQuery|Query $query): array
    {
        /** @var TranscriptUpdatesQuery $query */
        return $this->updates->page($query->unreadOnly, $query->afterAt, $query->after);
    }
}
