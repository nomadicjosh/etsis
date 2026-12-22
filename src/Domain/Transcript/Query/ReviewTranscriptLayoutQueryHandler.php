<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transcript\Service\TranscriptDesignService;

/** The service authorizes, locks, verifies and audits. */
final readonly class ReviewTranscriptLayoutQueryHandler implements QueryHandler
{
    public function __construct(private TranscriptDesignService $layouts)
    {
    }

    public function handle(ReviewTranscriptLayoutQuery|Query $query): array
    {
        /** @var ReviewTranscriptLayoutQuery $query */
        return $this->layouts->review($query->id, $query->version, $query->definition, $query->reason);
    }
}
