<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\DegreeAudit\Service\AcademicPolicyEvaluator;
use Domain\DegreeAudit\Service\RetainedAttemptReader;
use Domain\Gradebook\Service\RetainedGradingReader;
use Domain\Registration\Service\RetainedSectionReader;
use Domain\Transcript\Service\TranscriptCalculationService;
use Domain\Transcript\Service\TranscriptGpaService;
use EventStoreFixture;
use SisFixture;

final class TranscriptCalculationFixture
{
    public static function service(SisFixture $fixture): TranscriptCalculationService
    {
        $history = EventStoreFixture::history($fixture->connection->queryBuilder());
        return new TranscriptCalculationService(
            new TranscriptGpaService(new RetainedGradingReader($history)),
            new AcademicPolicyEvaluator(),
            new RetainedAttemptReader(new RetainedSectionReader($history))
        );
    }
}
