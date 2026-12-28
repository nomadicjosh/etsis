<?php

declare(strict_types=1);

namespace Domain\Lms\Service;

use Domain\Access\Repository\AccessRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Lms\Repository\MoodleBindingRepository;
use Domain\Lms\Repository\MoodleContactPrivacyRepository;
use Domain\Lms\Repository\MoodlePersonLinkRepository;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Service\Clock;
use Domain\Shared\Service\DirectoryRestrictions;
use Domain\Shared\ValueObject\EntityId;

/**
 * Background step that keeps a directory-restricted person's Moodle contact details out of view. The person stays in
 * their course participant lists; Moodle is asked to hide their email from other participants and remove their phone
 * numbers and profile picture. Each linked person is checked again about once an hour, and a status that cannot be
 * read counts as restricted. Lifting a restriction changes nothing in Moodle: the person can add details again there.
 */
final readonly class MoodleContactPrivacyService
{
    /** Linked people checked per step. */
    public const int BATCH = 25;
    /** Moodle calls per step. */
    public const int SENDS = 3;
    /** Seconds before a person is checked again. */
    public const int RECHECK = 3600;

    public function __construct(
        private MoodleSectionSyncPolicy $policy,
        private MoodleBindingRepository $bindings,
        private MoodlePersonLinkRepository $people,
        private MoodleContactPrivacyRepository $privacy,
        private MoodleContactPrivacyPolicy $settings,
        private DirectoryRestrictions $restrictions,
        private MoodleContactPrivacyGateway $remote,
        private AccessRepository $roles,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {
    }

    public function runOne(): string
    {
        if (!$this->policy->enabled()) {
            return "disabled";
        }
        $actor = $this->authority();
        $binding = $this->bindings->current();
        if ($binding === null) {
            return "idle";
        }
        $now = $this->clock->now()->getTimestamp();
        $hide = $this->settings->hideRestrictedContact();
        $checked = 0;
        foreach ($this->privacy->due($binding->id, $now - self::RECHECK, self::BATCH) as $row) {
            $person = new EntityId($row["person_id"]);
            $hidden = false;
            if ($hide) {
                try {
                    $hidden = $this->restrictions->restricted($person);
                } catch (\Throwable) {
                    // Fail closed: an unreadable status is treated as a restriction.
                    $hidden = true;
                }
            }
            $this->transactions->run(
                fn() => $this->privacy->observe($binding->id, $person, $row["moodle_user_id"], $hidden, $now),
            );
            $checked++;
        }
        $sent = 0;
        $failed = 0;
        for ($i = 0; $i < self::SENDS; $i++) {
            $claim = $this->transactions->run(fn() => $this->privacy->claim($binding->id, $now, 120));
            if ($claim === null) {
                break;
            }
            $id = new EntityId($claim["id"]);
            $person = new EntityId($claim["person_id"]);
            $link = $this->people->forPerson($binding->id, $person);
            if (!$claim["hidden"] || $link === null) {
                // Nothing to remove: either no restriction applies or the Moodle link is gone.
                $this->privacy->applied($id, $claim["version"]);
                continue;
            }
            if ($link->external->value !== $claim["moodle_user_id"]) {
                $this->privacy->retry($id, $claim["version"], $now + 300, "link_changed");
                continue;
            }
            try {
                if (
                    $this->authority()->value !== $actor->value || $this->bindings->current()?->describe() !==
                    $binding->describe()
                ) {
                    throw new AccessDeniedException("The synchronization authority changed.");
                }
                $this->remote->hideContact($binding, [
                    "person" => $person->value,
                    "user" => $claim["moodle_user_id"],
                    "version" => $claim["version"],
                ]);
                $this->transactions->run(function () use ($id, $claim, $actor, $person): void {
                    $this->privacy->applied($id, $claim["version"]);
                    $this->audit->record($actor, "moodle.contact_privacy_applied", $person);
                });
                $sent++;
            } catch (\Throwable) {
                $delay = min(3600, 60 * (2 ** min(6, $claim["attempts"])));
                $this->privacy->retry($id, $claim["version"], $now + $delay, "retry");
                $failed++;
            }
        }
        return match (true) {
            $sent > 0 => "privacy_synchronized",
            $failed > 0 => "privacy_retry",
            $checked > 0 => "privacy_checked",
            default => "idle",
        };
    }

    private function authority(): EntityId
    {
        $actor = $this->policy->actor();
        $this->roles->requireUser($actor);
        foreach ([MoodleAdministrationService::MANAGE, "sis:student:read", "sis:person:manage"] as $permission) {
            if (!$this->roles->allows($actor->value, $permission)) {
                throw new AccessDeniedException("The integration account needs current synchronization authority.");
            }
        }
        return $actor;
    }
}
