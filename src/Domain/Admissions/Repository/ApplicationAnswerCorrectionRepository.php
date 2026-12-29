<?php

declare(strict_types=1);

namespace Domain\Admissions\Repository;

use Domain\Admissions\ApplicationAnswerCorrection;
use Domain\Shared\ValueObject\EntityId;

/** Encrypted working requests to correct one submitted application answer. */
interface ApplicationAnswerCorrectionRepository
{
    public function find(EntityId $application, EntityId $id): ?ApplicationAnswerCorrection;

    public function count(EntityId $application): int;

    /** @return list<string> Question keys that have an open request on this application. */
    public function openFields(EntityId $application): array;

    /** @return list<ApplicationAnswerCorrection> At most eleven requests, newest first. */
    public function page(EntityId $application, ?EntityId $owner, bool $finished, ?EntityId $after): array;

    public function save(ApplicationAnswerCorrection $correction, ?int $expectedVersion): void;
}
