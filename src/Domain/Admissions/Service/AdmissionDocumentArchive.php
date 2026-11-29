<?php

declare(strict_types=1);

namespace Domain\Admissions\Service;

use Domain\Shared\Backup\BackupBudget;
use Domain\Shared\ValueObject\EntityId;

/** Operational byte placement. It neither verifies evidence nor changes an admission decision. */
interface AdmissionDocumentArchive
{
    public function completeStaged(EntityId $application, EntityId $document): bool;
    public function offload(EntityId $application, EntityId $document): bool;
    public function cache(EntityId $application, EntityId $document): bool;
    public function assertBackupReady(BackupBudget $budget): void;
}
