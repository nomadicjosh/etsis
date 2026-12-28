<?php

declare(strict_types=1);

require_once dirname(__DIR__) . "/Support/SisFixture.php";

use Domain\Lms\Service\MoodleContactPrivacyGateway;
use Domain\Lms\Service\MoodleContactPrivacyPolicy;
use Domain\Lms\Service\MoodleContactPrivacyService;
use Domain\Lms\Service\MoodleSectionSyncPolicy;
use Domain\Lms\ValueObject\MoodleBinding;
use Domain\Lms\ValueObject\MoodleExternalId;
use Domain\Lms\ValueObject\MoodlePersonLink;
use Domain\Shared\Service\DirectoryRestrictions;
use Domain\Shared\ValueObject\DateRange;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Restriction;
use Domain\Student\Service\CurrentDirectoryRestrictions;
use Infrastructure\Lms\SqlMoodleBindingRepository;
use Infrastructure\Lms\SqlMoodleContactPrivacyRepository;
use Infrastructure\Lms\SqlMoodlePersonLinkRepository;
use Infrastructure\Persistence\Repository\SqlAccessRepository;
use PHPUnit\Framework\TestCase;

/**
 * Directory-restricted people stay in their Moodle courses; their contact details are hidden through the background
 * step. Every person, account and Moodle reply here is fictional.
 */
final class MoodleContactPrivacyTest extends TestCase
{
    private SisFixture $f;
    private MoodleBinding $binding;
    private SqlMoodlePersonLinkRepository $links;
    private object $remote;
    private object $settings;
    private object $sync;

    protected function setUp(): void
    {
        $this->f = $f = new SisFixture();
        $bindings = new SqlMoodleBindingRepository($f->sql);
        $this->binding = new MoodleBinding(
            EntityId::generate(),
            str_repeat("a", 64),
            str_repeat("b", 64),
            $f->access->actor,
            "2026-08-10T17:00:00Z",
        );
        $bindings->add($this->binding, "fictional-encrypted");
        $this->links = new SqlMoodlePersonLinkRepository($f->sql);
        $roles = new SqlAccessRepository($f->sql);
        $roles->assign(
            \Domain\Access\Enum\GrantKind::UserRole,
            $f->access->actor,
            $roles->roleNamed("super")->id,
            true,
        );
        $this->remote = new class implements MoodleContactPrivacyGateway {
            public array $calls = [];
            public bool $fail = false;
            public function hideContact(MoodleBinding $binding, array $member): void
            {
                TestCase::assertFalse($GLOBALS["privacyFixture"]->connection->pdo->inTransaction());
                if ($this->fail) {
                    throw new \Domain\Lms\Exception\MoodleConnectionUnavailableException();
                }
                $this->calls[] = $member;
            }
        };
        $GLOBALS["privacyFixture"] = $f;
        $this->settings = new class implements MoodleContactPrivacyPolicy {
            public bool $on = true;
            public function hideRestrictedContact(): bool
            {
                return $this->on;
            }
        };
        $this->sync = new class ($f->access->actor) implements MoodleSectionSyncPolicy {
            public bool $on = true;
            public function __construct(private EntityId $id)
            {
            }
            public function enabled(): bool
            {
                return $this->on;
            }
            public function actor(): EntityId
            {
                return $this->id;
            }
            public function beforeDays(): int
            {
                return 14;
            }
            public function afterDays(): int
            {
                return 7;
            }
        };
    }

    private function service(?DirectoryRestrictions $restrictions = null): MoodleContactPrivacyService
    {
        $f = $this->f;
        return new MoodleContactPrivacyService(
            $this->sync,
            new SqlMoodleBindingRepository($f->sql),
            $this->links,
            new SqlMoodleContactPrivacyRepository($f->sql),
            $this->settings,
            $restrictions ?? new CurrentDirectoryRestrictions(
                $f->admissions,
                $f->restrictionLedger(),
                new \Domain\Person\Service\DirectoryPrivacyLedger(
                    \EventStoreFixture::history($f->connection->queryBuilder()),
                ),
                $f->clock,
            ),
            $this->remote,
            new SqlAccessRepository($f->sql),
            $f->transactions,
            $f->audit,
            $f->clock,
        );
    }

    private function linked(string $moodleUser): \Domain\Student\Student
    {
        $student = $this->f->student();
        $this->links->add(
            new MoodlePersonLink(
                EntityId::generate(),
                $this->binding->id,
                $student->personId,
                new MoodleExternalId($moodleUser),
                $this->f->access->actor,
                "2026-08-10T17:00:00Z",
            ),
            "fictional-person-link",
        );
        return $student;
    }

    /** An active FERPA-coded restriction, as staff record one; it may end on a given day. */
    private function restrictDirectory(EntityId $person, string $from = "2026-08-01", ?string $until = null): void
    {
        $this->f->restrictions()->create(
            new Restriction(
                EntityId::generate(),
                $person,
                "FERPA",
                0,
                new DateRange(
                    new DateTimeImmutable($from),
                    $until === null ? null : new DateTimeImmutable($until),
                ),
            ),
            "Fictional directory request.",
        );
    }

    private function later(int $seconds): void
    {
        $this->f->clock->time = $this->f->clock->time->modify("+" . $seconds . " seconds");
    }

    public function testOnlyRestrictedPeopleHaveContactDetailsHiddenWithReferencesOnly(): void
    {
        $restricted = $this->linked("501");
        $this->linked("502");
        $this->restrictDirectory($restricted->personId);
        self::assertSame("privacy_synchronized", $this->service()->runOne());
        self::assertSame(
            [["person" => $restricted->personId->value, "user" => "501", "version" => 1]],
            $this->remote->calls,
        );
        self::assertSame(["moodle.contact_privacy_applied"], array_column(
            $this->f->audit->forSubject($restricted->personId),
            "action",
        ));
        // Nothing more until the hourly recheck; an unchanged recheck sends nothing.
        self::assertSame("idle", $this->service()->runOne());
        $this->later(3601);
        self::assertSame("privacy_checked", $this->service()->runOne());
        self::assertCount(1, $this->remote->calls);
    }

    public function testARestrictionNotYetActiveDoesNotCountUntilItsStartDate(): void
    {
        $student = $this->linked("501");
        $this->restrictDirectory($student->personId, "2026-09-01");
        self::assertSame("privacy_checked", $this->service()->runOne());
        self::assertSame([], $this->remote->calls);
        // The restriction starts later without any new write; the hourly recheck notices it.
        $this->f->clock->time = new DateTimeImmutable("2026-09-01T12:00:00Z");
        self::assertSame("privacy_synchronized", $this->service()->runOne());
        self::assertSame("501", $this->remote->calls[0]["user"]);
    }

    public function testTheDefaultPersonDirectorySettingIsNotARestriction(): void
    {
        $student = $this->linked("501");
        self::assertTrue($this->f->admissions->person($student->personId)->directoryRestricted);
        self::assertSame("privacy_checked", $this->service()->runOne());
        self::assertSame([], $this->remote->calls);
    }

    public function testAnUnreadableStatusIsTreatedAsRestricted(): void
    {
        $student = $this->linked("501");
        $failing = new class implements DirectoryRestrictions {
            public function restricted(EntityId $person): bool
            {
                throw new \Domain\Shared\EventSourcing\HistoryReadLimitException("Fictional budget exhausted.");
            }
        };
        self::assertSame("privacy_synchronized", $this->service($failing)->runOne());
        self::assertSame($student->personId->value, $this->remote->calls[0]["person"]);
    }

    public function testTheSwitchOffSendsNothingAndTurningItBackOnHidesAgain(): void
    {
        $student = $this->linked("501");
        $this->restrictDirectory($student->personId);
        $this->settings->on = false;
        self::assertSame("privacy_checked", $this->service()->runOne());
        self::assertSame([], $this->remote->calls);
        $this->settings->on = true;
        $this->later(3601);
        self::assertSame("privacy_synchronized", $this->service()->runOne());
        self::assertSame(2, $this->remote->calls[0]["version"]);
    }

    public function testLiftingARestrictionRestoresNothingAndARenewedRestrictionHidesAgain(): void
    {
        $student = $this->linked("501");
        $this->restrictDirectory($student->personId, "2026-08-01", "2026-08-20");
        $this->service()->runOne();
        $this->f->clock->time = new DateTimeImmutable("2026-08-21T12:00:00Z");
        self::assertSame("privacy_checked", $this->service()->runOne());
        self::assertCount(1, $this->remote->calls);
        $this->restrictDirectory($student->personId, "2026-08-21");
        $this->later(3601);
        self::assertSame("privacy_synchronized", $this->service()->runOne());
        self::assertSame([1, 3], array_column($this->remote->calls, "version"));
    }

    public function testAFailedMoodleCallIsRetriedLaterWithTheSameVersion(): void
    {
        $student = $this->linked("501");
        $this->restrictDirectory($student->personId);
        $this->remote->fail = true;
        self::assertSame("privacy_retry", $this->service()->runOne());
        $row = $this->f->sql->one("sis_moodle_contact_privacy", ["person_id" => $student->personId->value]);
        self::assertSame([1, 0, 1], [(int) $row["version"], (int) $row["applied_version"], (int) $row["attempts"]]);
        $this->remote->fail = false;
        self::assertSame("idle", $this->service()->runOne());
        $this->later(61);
        self::assertSame("privacy_synchronized", $this->service()->runOne());
        self::assertSame(
            [["person" => $student->personId->value, "user" => "501", "version" => 1]],
            $this->remote->calls,
        );
    }

    public function testDisabledSynchronizationAndLostAuthorityChangeNothing(): void
    {
        $student = $this->linked("501");
        $this->restrictDirectory($student->personId);
        $this->sync->on = false;
        self::assertSame("disabled", $this->service()->runOne());
        $this->sync->on = true;
        $this->f->sql->update("users", ["sign_in_enabled" => 0], ["user_id" => $this->f->access->actor->value]);
        try {
            $this->service()->runOne();
            self::fail("The integration account needs current authority.");
        } catch (\Domain\Shared\Exception\AccessDeniedException) {
        }
        self::assertSame([], $this->remote->calls);
        self::assertSame([], $this->f->sql->rows("sis_moodle_contact_privacy"));
    }

    public function testEachStepIsBounded(): void
    {
        for ($i = 0; $i < MoodleContactPrivacyService::BATCH + 2; $i++) {
            $this->restrictDirectory($this->linked((string) (600 + $i))->personId);
        }
        $this->service()->runOne();
        self::assertCount(MoodleContactPrivacyService::BATCH, $this->f->sql->rows("sis_moodle_contact_privacy"));
        self::assertCount(MoodleContactPrivacyService::SENDS, $this->remote->calls);
    }
}
