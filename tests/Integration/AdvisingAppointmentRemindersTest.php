<?php

declare(strict_types=1);

namespace Tests\Integration;

use Application\Service\CampusCalendarLinks;
use Application\View\AppointmentReminderEmail;
use DateTimeImmutable;
use Domain\Advising\Service\AppointmentReminderWorker;
use Domain\Shared\Service\InstitutionIdentity;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Service\EmailVerificationPolicy;
use Infrastructure\Persistence\Repository\SqlAppointmentReminderRepository;
use PHPUnit\Framework\TestCase;
use Qubus\Config\Collection;
use Tests\Support\AdvisingAppointmentsFixture;
use Tests\Support\FictionalReminderMail;

final class AdvisingAppointmentRemindersTest extends TestCase
{
    private const string EMAIL = 'reminder.student@example.invalid';

    private AdvisingAppointmentsFixture $f;
    private FictionalReminderMail $mail;

    protected function setUp(): void
    {
        require_once dirname(__DIR__) . '/Support/AdvisingAppointmentsFixture.php';
        require_once dirname(__DIR__) . '/Support/FictionalReminderMail.php';
        $this->f = new AdvisingAppointmentsFixture();
        $this->f->sis->sql->update('users', ['email' => self::EMAIL], ['user_id' => $this->f->owner->value]);
        $this->mail = new FictionalReminderMail();
        // A named zone, so person-facing times can name it in full.
        $this->at('2026-08-10T10:00:00-07:00');
    }

    private function now(): int
    {
        return $this->f->sis->clock->now()->getTimestamp();
    }

    private function worker(bool $enabled = true, ?string $institution = null): AppointmentReminderWorker
    {
        $s = $this->f->sis;
        $config = Collection::factory([]);
        $config->setConfigKey('app', ['url' => 'https://campus.example.invalid/sis']);
        return new AppointmentReminderWorker(
            new SqlAppointmentReminderRepository($s->sql, $s->dropCipher, $s->transactions),
            new AppointmentReminderEmail(new CampusCalendarLinks($config), new class ($institution) implements
                InstitutionIdentity
            {
                public function __construct(private ?string $name)
                {
                }

                public function name(): ?string
                {
                    return $this->name;
                }
            }),
            $this->mail,
            $s->transactions,
            $s->clock,
            new class ($enabled) implements EmailVerificationPolicy {
                public function __construct(private bool $enabled)
                {
                }

                public function requiredForApplications(): bool
                {
                    return false;
                }

                public function deliveryEnabled(): bool
                {
                    return $this->enabled;
                }

                public function origin(): string
                {
                    return 'https://campus.example.invalid/sis';
                }
            },
        );
    }

    private function at(string $instant): void
    {
        $this->f->sis->clock->time = new DateTimeImmutable($instant)
            ->setTimezone(new \DateTimeZone('America/Los_Angeles'));
    }

    private function reminders(): array
    {
        return $this->f->sis->sql->rows(SqlAppointmentReminderRepository::TABLE);
    }

    private static function unfold(string $calendar): string
    {
        return str_replace("\r\n ", '', $calendar);
    }

    public function testReminderIsDueOnlyWithinTheDayBeforeAndSentOnceWithACalendarFile(): void
    {
        // Fixture clock: Aug 10, 2026 10:00 Pacific; the appointment is Aug 11, 2026 15:00-15:30 Pacific.
        $id = $this->f->schedule(null, 'staff', $this->f->time('2026-08-11T15:00', '2026-08-11T15:30'))['id'];
        $first = $this->worker()->run();
        self::assertSame(0, $first['queued'], 'Not yet within 24 hours of the start.');
        self::assertSame([], $this->mail->sent);

        $this->at('2026-08-10T15:00:00-07:00');
        $due = $this->worker()->run();
        self::assertSame(['queued' => 1, 'examined' => 1, 'sent' => 1, 'skipped' => 0, 'uncertain' => 0,
            'pruned' => 0], $due);
        self::assertCount(1, $this->mail->sent);
        $sent = $this->mail->sent[0];
        self::assertSame(self::EMAIL, $sent['recipient']);
        self::assertSame('advising-appointment.ics', $sent['filename']);
        self::assertSame('Reminder: advising appointment on Aug 11', $sent['subject']);
        self::assertStringContainsString('your advising appointment with Fictional Advisor.', $sent['body']);
        self::assertStringContainsString(
            'When: Tuesday, August 11, 2026, 3:00 pm to 3:30 pm Pacific Daylight Time',
            $sent['body'],
        );
        self::assertStringContainsString('https://campus.example.invalid/sis/portal/timetable/', $sent['body']);
        // The appointment wording can be a reason or private detail; it stays in the portal.
        self::assertStringNotContainsString('Fictional meeting instructions', $sent['body']);
        self::assertStringNotContainsString('Fictional meeting instructions', self::unfold($sent['calendar']));

        $calendar = self::unfold($sent['calendar']);
        self::assertStringStartsWith("BEGIN:VCALENDAR\r\nVERSION:2.0\r\n", $calendar);
        self::assertStringContainsString("\r\nMETHOD:PUBLISH\r\n", $calendar);
        self::assertStringContainsString("\r\nDTSTART:20260811T220000Z\r\n", $calendar);
        self::assertStringContainsString("\r\nDTEND:20260811T223000Z\r\n", $calendar);
        self::assertStringContainsString("\r\nSEQUENCE:1\r\n", $calendar);
        self::assertStringContainsString("\r\nSTATUS:CONFIRMED\r\n", $calendar);
        self::assertStringContainsString(
            "\r\nUID:" . hash('sha256', 'advising-appointment:' . $this->f->owner->value . ':' . $id) . "@etsis\r\n",
            $calendar,
        );
        self::assertStringNotContainsString('Fictional Advisor', $calendar, 'No participant names in the file.');
        self::assertStringEndsWith("END:VCALENDAR\r\n", $calendar);
        foreach (explode("\r\n", rtrim($sent['calendar'], "\r\n")) as $line) {
            self::assertLessThanOrEqual(75, strlen($line), 'Calendar lines are folded at 75 octets.');
        }

        $this->at('2026-08-10T16:00:00-07:00');
        $again = $this->worker()->run();
        self::assertSame(0, $again['queued'] + $again['examined'] + $again['sent']);
        self::assertCount(1, $this->mail->sent, 'A repeated run never sends a second reminder.');
        self::assertSame('sent', $this->reminders()[0]['state']);
    }

    public function testInstitutionNameAppearsInTheSubject(): void
    {
        $this->f->schedule(null, 'staff', $this->f->time('2026-08-11T09:00', '2026-08-11T09:30'));
        $this->worker(institution: "Harbor\nCommunity College")->run();
        self::assertSame(
            'Reminder from Harbor Community College: advising appointment on Aug 11',
            $this->mail->sent[0]['subject'],
        );
    }

    public function testRescheduledAppointmentGetsAFreshReminderWithANewSequenceAndCancelledGetsNone(): void
    {
        $id = new EntityId($this->f->schedule(null, 'staff', $this->f->time(
            '2026-08-11T09:00',
            '2026-08-11T09:30',
        ))['id']);
        $this->worker()->run();
        self::assertCount(1, $this->mail->sent);

        $this->f->act($id, 'reschedule', 0, 'staff', $this->f->time('2026-08-11T08:00', '2026-08-11T08:30'));
        $this->at('2026-08-10T10:05:00-07:00');
        $result = $this->worker()->run();
        self::assertSame(1, $result['sent']);
        self::assertCount(2, $this->mail->sent);
        $calendar = self::unfold($this->mail->sent[1]['calendar']);
        self::assertStringContainsString("\r\nSEQUENCE:2\r\n", $calendar);
        self::assertStringContainsString("\r\nDTSTART:20260811T150000Z\r\n", $calendar);
        self::assertStringContainsString('8:00 am to 8:30 am Pacific Daylight Time', $this->mail->sent[1]['body']);

        $other = new EntityId($this->f->schedule(null, 'staff', $this->f->time(
            '2026-08-11T07:00',
            '2026-08-11T07:20',
        ))['id']);
        $this->f->act($other, 'cancel', 0);
        $this->at('2026-08-10T10:10:00-07:00');
        self::assertSame(0, $this->worker()->run()['queued']);
        self::assertCount(2, $this->mail->sent, 'A cancelled appointment gets no reminder.');
    }

    public function testChangeAfterQueuingSkipsTheStaleReminder(): void
    {
        $id = new EntityId($this->f->schedule(null, 'staff', $this->f->time(
            '2026-08-11T09:00',
            '2026-08-11T09:30',
        ))['id']);
        $repository = new SqlAppointmentReminderRepository(
            $this->f->sis->sql,
            $this->f->sis->dropCipher,
            $this->f->sis->transactions,
        );
        self::assertSame(1, $repository->stage('2026-08-10T17:00:00Z', '2026-08-11T17:00:00Z', 10, $this->now()));
        $this->f->act($id, 'cancel', 0);
        $result = $this->worker()->run();
        self::assertSame(1, $result['skipped']);
        self::assertSame(0, $result['sent']);
        self::assertSame([], $this->mail->sent);
        self::assertSame('skipped', $this->reminders()[0]['state']);
    }

    public function testNoReminderForAStartedAppointmentOrAChangedAccountLinkOrWithoutAnEmail(): void
    {
        $s = $this->f->sis;
        $repository = new SqlAppointmentReminderRepository($s->sql, $s->dropCipher, $s->transactions);
        // Queued, then the run comes only after the appointment started.
        $this->f->schedule(null, 'staff', $this->f->time('2026-08-10T11:00', '2026-08-10T11:30'));
        self::assertSame(1, $repository->stage('2026-08-10T17:00:00Z', '2026-08-11T17:00:00Z', 10, $this->now()));
        $this->at('2026-08-10T11:05:00-07:00');
        $late = $this->worker()->run();
        self::assertSame(1, $late['skipped']);
        self::assertSame(0, $late['queued'], 'An appointment that has started is not queued.');

        // No current sign-in email.
        $this->f->schedule(null, 'staff', $this->f->time('2026-08-11T09:00', '2026-08-11T09:30'));
        $s->sql->update('users', ['email' => ''], ['user_id' => $this->f->owner->value]);
        self::assertSame(1, $this->worker()->run()['skipped']);

        // The student's person record now belongs to another account: the earlier account is not told.
        $s->sql->update('users', ['email' => self::EMAIL], ['user_id' => $this->f->owner->value]);
        $this->f->schedule(null, 'staff', $this->f->time('2026-08-11T10:00', '2026-08-11T10:30'));
        $replacement = $s->user();
        $s->sql->update('users', ['email' => 'replacement.student@example.invalid'], [
            'user_id' => $replacement->value,
        ]);
        $person = $s->sql->rows('sis_students', ['id' => $this->f->student->value], 1)[0]['person_id'];
        $s->sql->update('sis_persons', ['owner_user_id' => $replacement->value], ['id' => $person]);
        self::assertSame(1, $this->worker()->run()['skipped']);
        self::assertSame([], $this->mail->sent);
        self::assertSame(['skipped', 'skipped', 'skipped'], array_column($this->reminders(), 'state'));
    }

    public function testUncertainHandoffIsNeverSentAgainAndInterruptedSendBecomesUncertain(): void
    {
        $this->f->schedule(null, 'staff', $this->f->time('2026-08-11T09:00', '2026-08-11T09:30'));
        $this->mail->fail = true;
        $result = $this->worker()->run();
        self::assertSame(1, $result['uncertain']);
        $this->mail->fail = false;
        $this->at('2026-08-10T10:30:00-07:00');
        $this->worker()->run();
        self::assertSame([], $this->mail->sent);
        self::assertSame('uncertain', $this->reminders()[0]['state']);

        // A run that stops mid-handoff leaves the row sending; once its lease runs out it is uncertain, not resent.
        $this->f->schedule(null, 'staff', $this->f->time('2026-08-11T10:00', '2026-08-11T10:20'));
        $repository = new SqlAppointmentReminderRepository(
            $this->f->sis->sql,
            $this->f->sis->dropCipher,
            $this->f->sis->transactions,
        );
        $repository->stage('2026-08-10T17:30:00Z', '2026-08-11T17:30:00Z', 10, $this->now());
        $job = $repository->claim(1000);
        self::assertNotNull($job);
        self::assertTrue($repository->beginSend(new EntityId($job['id']), (int) $job['version'], 1000));
        self::assertNull($repository->claim(1060), 'A live send lease is not claimed by a concurrent run.');
        $late = $repository->claim(1200);
        self::assertSame('uncertain', $late['state']);
        self::assertNull($repository->claim(1300));
    }

    public function testConcurrentRunsQueueEachRevisionOnce(): void
    {
        $this->f->schedule(null, 'staff', $this->f->time('2026-08-11T09:00', '2026-08-11T09:30'));
        $s = $this->f->sis;
        $one = new SqlAppointmentReminderRepository($s->sql, $s->dropCipher, $s->transactions);
        $two = new SqlAppointmentReminderRepository($s->sql, $s->dropCipher, $s->transactions);
        self::assertSame(1, $one->stage('2026-08-10T17:00:00Z', '2026-08-11T17:00:00Z', 10, $this->now()));
        self::assertSame(0, $two->stage('2026-08-10T17:00:00Z', '2026-08-11T17:00:00Z', 10, $this->now()));
        $claimed = $one->claim(10);
        self::assertNotNull($claimed);
        self::assertNull($two->claim(10), 'A claimed reminder is leased to one run.');
        self::assertCount(1, $this->reminders());
    }

    public function testDisabledDeliveryQueuesNothingAndOldRecordsArePruned(): void
    {
        $this->f->schedule(null, 'staff', $this->f->time('2026-08-11T09:00', '2026-08-11T09:30'));
        self::assertSame(0, $this->worker(enabled: false)->run()['queued']);
        self::assertSame([], $this->reminders());

        $this->worker()->run();
        self::assertCount(1, $this->reminders());
        $this->at('2026-09-10T10:00:01-07:00');
        self::assertSame(1, $this->worker()->run()['pruned']);
        self::assertSame([], $this->reminders());
    }

    public function testRetentionDisposalRemovesReminderRecordsWithTheAppointments(): void
    {
        $this->f->schedule(null, 'staff', $this->f->time('2026-08-11T09:00', '2026-08-11T09:30'));
        $this->worker()->run();
        self::assertCount(1, $this->reminders());
        $result = new \Infrastructure\Persistence\Repository\SqlAdvisingRetentionRepository($this->f->sis->sql)
            ->dispose($this->f->student);
        self::assertSame(1, $result['appointments']);
        self::assertSame([], $this->reminders());
    }
}
