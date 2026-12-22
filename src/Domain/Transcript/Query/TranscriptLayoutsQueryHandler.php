<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transcript\Service\TranscriptDesignService;

/** The service authorizes, locks, verifies and audits. */
final readonly class TranscriptLayoutsQueryHandler implements QueryHandler
{
    public function __construct(private TranscriptDesignService $layouts)
    {
    }

    public function handle(TranscriptLayoutsQuery|Query $query): array
    {
        /** @var TranscriptLayoutsQuery $query */
        return $this->layouts->page($query->after);
    }
}
