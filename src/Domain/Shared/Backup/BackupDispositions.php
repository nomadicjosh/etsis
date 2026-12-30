<?php

declare(strict_types=1);

namespace Domain\Shared\Backup;

/**
 * Removals the LIVE system approved, which an older restored copy would bring back. References only: no names,
 * contents or reasons.
 */
interface BackupDispositions
{
    /**
     * Admissions documents whose removal was approved (pending or completed byte removal).
     *
     * @return list<array{application:string,document:string}>
     */
    public function removedDocuments(int $limit): array;

    /**
     * Students whose advising records were deleted at or after the given Unix time.
     *
     * @return list<string>
     */
    public function advisingDisposedSince(int $since, int $limit): array;
}
