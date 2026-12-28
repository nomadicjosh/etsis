<?php

declare(strict_types=1);

namespace Application\Provider\Context;

/** Transcript bounded context: binds the ports declared under Domain\Transcript. */
final class TranscriptServiceProvider extends ContextServiceProvider
{
    public function ports(): array
    {
        return [
            \Domain\Transcript\Service\TranscriptStandingSource::class =>
                \Domain\Student\Service\StudentStandingLedger::class,
            \Domain\Transcript\Repository\TranscriptWorklistRepository::class =>
                \Infrastructure\Persistence\Repository\SqlTranscriptWorklistRepository::class,
            \Domain\Transcript\Repository\TranscriptUpdatesRepository::class =>
                \Infrastructure\Persistence\Repository\SqlTranscriptUpdatesRepository::class,
            \Domain\Transcript\Repository\TranscriptHoldRepository::class =>
                \Infrastructure\Persistence\Repository\SqlTranscriptHoldRepository::class,
            \Domain\Transcript\Repository\TranscriptReleasePolicyRepository::class =>
                \Infrastructure\Persistence\Repository\SqlTranscriptReleasePolicyRepository::class,
            \Domain\Transcript\Repository\TranscriptDesignRepository::class =>
                \Infrastructure\Persistence\Repository\SqlTranscriptDesignRepository::class,
            \Domain\Transcript\Repository\TranscriptRepository::class =>
                \Infrastructure\Persistence\Repository\SqlTranscriptRepository::class,
            \Domain\Transcript\Repository\TranscriptArtifactRepository::class =>
                \Infrastructure\Persistence\Repository\SqlTranscriptArtifactRepository::class,
            \Domain\Transcript\Service\TranscriptDocumentRenderer::class =>
                \Infrastructure\Documents\ProtectedTranscriptRenderer::class,
        ];
    }

    protected function wire(): void
    {
        $this->codefy->delegate(\Domain\Transcript\ValueObject\TranscriptIssuer::class, function () {
            return new \Domain\Transcript\ValueObject\TranscriptIssuer(
                $this->codefy->configContainer->string("transcript.issuer_name", ""),
                $this->codefy->configContainer->string("transcript.issuer_address", ""),
            );
        });
        $this->codefy->delegate(\Domain\Transcript\Service\TranscriptLayoutCatalog::class, function () {
            return new \Infrastructure\Documents\RegisteredTranscriptLayouts(
                $this->codefy->configContainer->string('transcript.default_layout', 'classic-letter'),
                $this->codefy->make(\Domain\Transcript\Service\TranscriptDesignLedger::class),
            );
        });
    }
}
