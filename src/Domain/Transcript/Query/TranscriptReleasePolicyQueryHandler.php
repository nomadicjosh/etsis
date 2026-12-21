<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transcript\Service\TranscriptReleasePolicyService;

/** The service authorizes the reader and takes its locks. */
final readonly class TranscriptReleasePolicyQueryHandler implements QueryHandler
{
    public function __construct(private TranscriptReleasePolicyService $policies)
    {
    }

    public function handle(TranscriptReleasePolicyQuery|Query $query): array
    {
        /** @var TranscriptReleasePolicyQuery $query */
        return $this->policies->current();
    }
}
