<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use DateTimeImmutable;
use Domain\Aid\ValueObject\FederalSubmission;
use Domain\Aid\ValueObject\FederalFile;
use Domain\Aid\ValueObject\FederalResponse;
use Domain\Shared\ValueObject\EntityId;

/** Restricted protocol/source port. Its wire bytes never enter ordinary responses, logs or job payloads. */
interface PellFederalProtocol
{
    public function documentId(
        DateTimeImmutable $instant,
        string $routing,
    ): string;
    public function build(
        EntityId $file,
        string $documentId,
        #[\SensitiveParameter] array $award,
        #[\SensitiveParameter] array $facts,
        bool $retained = false,
    ): FederalSubmission;
    public function correlate(
        FederalFile $request,
        #[\SensitiveParameter] string $response,
    ): FederalResponse;
    public function correlateWeb(
        FederalFile $origin,
        #[\SensitiveParameter] string $response
    ): FederalResponse;
}
