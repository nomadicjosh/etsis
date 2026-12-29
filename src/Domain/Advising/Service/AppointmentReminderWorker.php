<?php

declare(strict_types=1);

namespace Domain\Advising\Service;

use DateTimeZone;
use Domain\Advising\Repository\AppointmentReminderRepository;
use Domain\Communications\Service\CalendarMailTransport;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Service\EmailVerificationPolicy;
use Throwable;

/**
 * Emails the student a reminder, with a calendar file, once their scheduled advising appointment starts within the
 * next 24 hours. One reminder per appointment revision: a rescheduled appointment gets a fresh one for its new time,
 * and a cancelled one gets none. SMTP cannot promise exactly-once delivery, so a handoff that began but was not
 * confirmed is kept as uncertain and never sent again. Delivery records are discarded after thirty days.
 */
final readonly class AppointmentReminderWorker
{
    public const int WINDOW_SECONDS = 86400;
    public const int RETENTION_SECONDS = 2592000;
    public const int STAGE_LIMIT = 200;

    public function __construct(
        private AppointmentReminderRepository $records,
        private AppointmentReminderComposer $composer,
        private CalendarMailTransport $mail,
        private UnitOfWork $transactions,
        private Clock $clock,
        private EmailVerificationPolicy $policy,
    ) {
    }

    /** @return array{queued:int,examined:int,sent:int,skipped:int,uncertain:int,pruned:int} */
    public function run(int $limit = 20): array
    {
        if ($limit < 1 || $limit > 50) {
            throw new \InvalidArgumentException();
        }
        $result = ['queued' => 0, 'examined' => 0, 'sent' => 0, 'skipped' => 0, 'uncertain' => 0, 'pruned' => 0];
        $now = $this->clock->now();
        $result['pruned'] = $this->transactions->run(fn (): int => $this->records->prune(
            $now->getTimestamp() - self::RETENTION_SECONDS,
            self::STAGE_LIMIT,
        ));
        if (!$this->policy->deliveryEnabled()) {
            return $result;
        }
        // Configuration problems stop the run before anything is queued or claimed.
        $this->mail->assertReady();
        $utc = new DateTimeZone('UTC');
        $from = $now->setTimezone($utc);
        $result['queued'] = $this->records->stage(
            $from->format('Y-m-d\TH:i:s\Z'),
            $from->modify('+' . self::WINDOW_SECONDS . ' seconds')->format('Y-m-d\TH:i:s\Z'),
            self::STAGE_LIMIT,
            $now->getTimestamp(),
        );
        $until = microtime(true) + 20;
        while ($result['examined'] < $limit && microtime(true) < $until) {
            $job = $this->transactions->run(fn () => $this->records->claim($this->clock->now()->getTimestamp()));
            if ($job === null) {
                break;
            }
            $result['examined']++;
            if ($job['state'] === 'uncertain') {
                $result['uncertain']++;
                continue;
            }
            $id = new EntityId($job['id']);
            $message = $this->message($job);
            if ($message === null) {
                $this->transactions->run(fn () => $this->records->finish(
                    $id,
                    (int) $job['version'],
                    'skipped',
                    $this->clock->now()->getTimestamp(),
                ));
                $result['skipped']++;
                continue;
            }
            $started = $this->transactions->run(fn (): bool => $this->records->beginSend(
                $id,
                (int) $job['version'],
                $this->clock->now()->getTimestamp(),
            ));
            if (!$started) {
                continue;
            }
            $state = 'sent';
            try {
                $this->mail->sendWithCalendar(
                    new EntityId($job['attempt_id']),
                    $message['recipient'],
                    $message['subject'],
                    $message['body'],
                    $message['calendar'],
                    $message['filename'],
                );
            } catch (Throwable) {
                $state = 'uncertain';
            }
            unset($message);
            $this->transactions->run(fn () => $this->records->finish(
                $id,
                (int) $job['version'] + 1,
                $state,
                $this->clock->now()->getTimestamp(),
            ));
            $result[$state]++;
        }
        return $result;
    }

    /**
     * The reminder for a claimed job, or null when the appointment was cancelled, rescheduled, finished, has started
     * or can no longer be verified, or its student account has no current email.
     *
     * @param array<string,mixed> $job
     * @return array{recipient:string,subject:string,body:string,calendar:string,filename:string}|null
     */
    private function message(array $job): ?array
    {
        try {
            $appointment = $this->records->appointment(new EntityId($job['appointment_id']));
            if ($appointment === null) {
                return null;
            }
            $facts = $appointment->facts();
            $now = $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
            if (
                $facts['status'] !== 'scheduled' || (int) $facts['version'] !== (int) $job['appointment_version']
                || $facts['time']['starts_at'] !== $job['starts_at'] || $facts['time']['starts_at'] <= $now
                || $facts['student_id'] !== $job['student_id']
            ) {
                return null;
            }
            $recipient = $this->records->recipient(
                new EntityId($facts['owner_user_id']),
                new EntityId($facts['student_id']),
            );
            $host = $this->records->hostName(new EntityId($facts['host_person_id']));
            if ($recipient === null || $host === null) {
                return null;
            }
            return ['recipient' => $recipient] + $this->composer->compose($facts, $host);
        } catch (Throwable) {
            return null;
        }
    }
}
