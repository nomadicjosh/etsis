<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transcript\Service\TranscriptReleasePolicyService;

/** The service authorizes the reader and takes its locks. */
final readonly class SavedTranscriptReleasePolicyQueryHandler implements QueryHandler
{
    public function __construct(private TranscriptReleasePolicyService $policies)
    {
    }

    public function handle(SavedTranscriptReleasePolicyQuery|Query $query): array
    {
        /** @var SavedTranscriptReleasePolicyQuery $query */
        return $this->policies->saved();
    }
}
