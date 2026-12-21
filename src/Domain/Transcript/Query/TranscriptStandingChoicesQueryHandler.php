<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Transcript\Service\TranscriptReleasePolicyService;

/** The service authorizes the reader and takes its locks. */
final readonly class TranscriptStandingChoicesQueryHandler implements QueryHandler
{
    public function __construct(private TranscriptReleasePolicyService $policies)
    {
    }

    public function handle(TranscriptStandingChoicesQuery|Query $query): array
    {
        /** @var TranscriptStandingChoicesQuery $query */
        return $this->policies->standingChoices($query->search, $query->after);
    }
}
