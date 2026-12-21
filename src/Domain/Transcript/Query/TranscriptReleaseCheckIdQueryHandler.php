<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transcript\Service\TranscriptReleasePolicyService;

/** The service authorizes the reader and takes its locks. */
final readonly class TranscriptReleaseCheckIdQueryHandler implements QueryHandler
{
    public function __construct(private TranscriptReleasePolicyService $policies)
    {
    }

    public function handle(TranscriptReleaseCheckIdQuery|Query $query): EntityId
    {
        /** @var TranscriptReleaseCheckIdQuery $query */
        return $this->policies->checkId();
    }
}
