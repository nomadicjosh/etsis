<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transcript\Service\TranscriptDesignService;

/** The service authorizes, locks, verifies and audits. */
final readonly class PublishedTranscriptLayoutQueryHandler implements QueryHandler
{
    public function __construct(private TranscriptDesignService $layouts)
    {
    }

    public function handle(PublishedTranscriptLayoutQuery|Query $query): array
    {
        /** @var PublishedTranscriptLayoutQuery $query */
        return $this->layouts->confirmed(
            $query->id,
            $query->version,
            $query->definition,
            $query->reason,
            $query->operation,
            $query->token,
        );
    }
}
