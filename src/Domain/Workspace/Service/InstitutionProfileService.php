<?php

declare(strict_types=1);

namespace Domain\Workspace\Service;

use Domain\Audit\Repository\AuditTrail;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use Domain\Workspace\Repository\InstitutionProfileRepository;
use Domain\Workspace\ValueObject\EnrollmentVerificationNote;
use Domain\Workspace\ValueObject\InstitutionName;

/**
 * Administrators name the institution for messages and pages, choose which optional security notices are sent, and
 * choose whether directory-restricted people's contact details are hidden in Moodle, and choose whether students can
 * print their own enrollment verification letters (with an optional note on each letter). Saving sends nothing and
 * changes no record; the Moodle background step applies the privacy choice later.
 */
final readonly class InstitutionProfileService
{
    public const string PERMISSION = 'admin:institution:configure';

    public function __construct(
        private InstitutionProfileRepository $profiles,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {
    }

    private function authorize(?EntityId $expected = null): EntityId
    {
        $actor = $this->access->requirePermission(self::PERMISSION);
        // The setting lives in the staff workspace, so current workspace entry is required as well.
        if (
            $this->access->requirePermission('admin:dashboard')->value !== $actor->value
            || ($expected !== null && $expected->value !== $actor->value)
        ) {
            throw new AccessDeniedException();
        }
        return $actor;
    }

    /**
     * @return array{name: string, version: int, updated_at: ?string, maximum: int, notify_new_browser: bool,
     *     notify_sign_in_access: bool, moodle_hide_restricted_contact: bool, enrollment_verification_enabled: bool,
     *     enrollment_verification_note: string, note_maximum: int}
     */
    public function view(): array
    {
        $actor = $this->authorize();
        $row = $this->profiles->profile();
        $this->authorize($actor);
        return [
            'name' => InstitutionName::stored($row['name']) ?? '',
            'version' => $row['version'],
            'updated_at' => $row['updated_at'],
            'maximum' => InstitutionName::MAXIMUM,
            'notify_new_browser' => $row['notify_new_browser'],
            'notify_sign_in_access' => $row['notify_sign_in_access'],
            'moodle_hide_restricted_contact' => $row['moodle_hide_restricted_contact'],
            'enrollment_verification_enabled' => $row['enrollment_verification_enabled'],
            'enrollment_verification_note' => EnrollmentVerificationNote::stored($row['enrollment_verification_note']) ?? '',
            'note_maximum' => EnrollmentVerificationNote::MAXIMUM,
        ];
    }

    public function save(int $version, string $name): void
    {
        $actor = $this->authorize();
        $value = InstitutionName::from($name)->value;
        $this->transactions->run(function () use ($actor, $version, $value): void {
            $row = $this->profiles->profile(true);
            if ($row['version'] !== $version) {
                throw new ConcurrentModificationException();
            }
            $at = $this->clock->now()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
            if (!$this->profiles->save($value, $version, $actor, $at)) {
                throw new ConcurrentModificationException();
            }
            $this->audit->record($actor, 'institution.profile_updated', new EntityId(InstitutionProfileRepository::ID));
            $this->authorize($actor);
        });
    }

    /** Turns new-browser and staff sign-in access notices on or off; other security notices are always sent. */
    public function saveNotices(int $version, bool $newBrowser, bool $signInAccess): void
    {
        $actor = $this->authorize();
        $this->transactions->run(function () use ($actor, $version, $newBrowser, $signInAccess): void {
            $row = $this->profiles->profile(true);
            if ($row['version'] !== $version) {
                throw new ConcurrentModificationException();
            }
            $at = $this->clock->now()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
            if (!$this->profiles->saveNotices($newBrowser, $signInAccess, $version, $actor, $at)) {
                throw new ConcurrentModificationException();
            }
            $this->audit->record(
                $actor,
                'institution.security_notices_updated',
                new EntityId(InstitutionProfileRepository::ID),
            );
            $this->authorize($actor);
        });
    }

    /** Turns on or off hiding directory-restricted people's email, phone numbers and picture in Moodle. */
    public function saveMoodlePrivacy(int $version, bool $hideRestrictedContact): void
    {
        $actor = $this->authorize();
        $this->transactions->run(function () use ($actor, $version, $hideRestrictedContact): void {
            $row = $this->profiles->profile(true);
            if ($row['version'] !== $version) {
                throw new ConcurrentModificationException();
            }
            $at = $this->clock->now()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
            if (!$this->profiles->saveMoodlePrivacy($hideRestrictedContact, $version, $actor, $at)) {
                throw new ConcurrentModificationException();
            }
            $this->audit->record(
                $actor,
                'institution.moodle_privacy_updated',
                new EntityId(InstitutionProfileRepository::ID),
            );
            $this->authorize($actor);
        });
    }

    /** Turns student enrollment verification letters on or off and sets the note printed on each letter. */
    public function saveEnrollmentVerification(int $version, bool $enabled, string $note): void
    {
        $actor = $this->authorize();
        $value = EnrollmentVerificationNote::from($note)->value;
        $this->transactions->run(function () use ($actor, $version, $enabled, $value): void {
            $row = $this->profiles->profile(true);
            if ($row['version'] !== $version) {
                throw new ConcurrentModificationException();
            }
            $at = $this->clock->now()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
            if (!$this->profiles->saveEnrollmentVerification($enabled, $value, $version, $actor, $at)) {
                throw new ConcurrentModificationException();
            }
            $this->audit->record(
                $actor,
                'institution.enrollment_verification_updated',
                new EntityId(InstitutionProfileRepository::ID),
            );
            $this->authorize($actor);
        });
    }
}
