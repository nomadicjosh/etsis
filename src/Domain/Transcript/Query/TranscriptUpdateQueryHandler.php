<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transcript\Service\TranscriptUpdatesService;

/** The service authorizes the owner and verifies the notice against its transcript request. */
final readonly class TranscriptUpdateQueryHandler implements QueryHandler
{
    public function __construct(private TranscriptUpdatesService $updates)
    {
    }

    public function handle(TranscriptUpdateQuery|Query $query): array
    {
        /** @var TranscriptUpdateQuery $query */
        return $this->updates->detail($query->notice);
    }
}
