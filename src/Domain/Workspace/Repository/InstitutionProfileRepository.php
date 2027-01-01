<?php

declare(strict_types=1);

namespace Domain\Workspace\Repository;

use Domain\Shared\ValueObject\EntityId;

/** The single institution profile row; ordinary configuration with change auditing, not an event stream. */
interface InstitutionProfileRepository
{
    public const string ID = '00000000000000000000000001';

    /**
     * @return array{name: ?string, version: int, updated_at: ?string, notify_new_browser: bool,
     *     notify_sign_in_access: bool, moodle_hide_restricted_contact: bool, enrollment_verification_enabled: bool,
     *     enrollment_verification_note: ?string}
     */
    public function profile(bool $lock = false): array;

    /** Saves when the stored version still equals $version; returns false when it moved. */
    public function save(?string $name, int $version, EntityId $actor, string $at): bool;

    /** Saves the security notice switches when the stored version still equals $version. */
    public function saveNotices(bool $newBrowser, bool $signInAccess, int $version, EntityId $actor, string $at): bool;

    /** Saves the Moodle contact privacy switch when the stored version still equals $version. */
    public function saveMoodlePrivacy(bool $hideRestrictedContact, int $version, EntityId $actor, string $at): bool;

    /** Saves the enrollment verification switch and letter note when the stored version still equals $version. */
    public function saveEnrollmentVerification(
        bool $enabled,
        ?string $note,
        int $version,
        EntityId $actor,
        string $at,
    ): bool;
}
