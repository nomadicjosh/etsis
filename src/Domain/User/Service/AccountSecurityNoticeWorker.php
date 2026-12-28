<?php

declare(strict_types=1);

namespace Domain\User\Service;

use Domain\Communications\Service\MailTransport;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Repository\AccountSecurityNoticeRepository;
use Domain\User\Repository\SignInBrowserRepository;

/**
 * Explicit bounded delivery of staged account security notices. SMTP cannot promise exactly-once delivery: a notice
 * whose handoff began but was not confirmed is kept as uncertain and never handed off again by the worker; only an
 * operator can queue it again after review. Notices are removed once sent, and any notice older than thirty days is
 * discarded whatever its state. Operator review receipts are discarded after a year, and remembered sign-in
 * browsers after 180 days unused.
 */
final readonly class AccountSecurityNoticeWorker
{
    public const int RETENTION_SECONDS = 2592000;
    public const int REVIEW_RETENTION_SECONDS = 31536000;

    public function __construct(
        private AccountSecurityNoticeRepository $records,
        private AccountSecurityNotices $notices,
        private MailTransport $mail,
        private UnitOfWork $transactions,
        private Clock $clock,
        private EmailVerificationPolicy $policy,
        private ?SignInBrowserRepository $browsers = null,
    ) {
    }

    /** @return array{examined:int,sent:int,uncertain:int,discarded:int,expired:int,waiting:int} */
    public function run(int $limit = 10): array
    {
        if ($limit < 1 || $limit > 20) {
            throw new \InvalidArgumentException();
        }
        $result = ['examined' => 0, 'sent' => 0, 'uncertain' => 0, 'discarded' => 0, 'expired' => 0, 'waiting' => 0];
        $now = $this->clock->now()->getTimestamp();
        $result['expired'] = $this->transactions->run(fn (): int => $this->records->expire(
            $now - self::RETENTION_SECONDS,
            $limit,
        ) + $this->records->expireReviews($now - self::REVIEW_RETENTION_SECONDS, $limit)
            // Browsers unused for 180 days are forgotten here too, for accounts that never sign in again.
            + ($this->browsers?->expire($now - SignInBrowsers::UNUSED_SECONDS, $limit) ?? 0));
        if (!$this->policy->deliveryEnabled()) {
            return $result;
        }
        // Configuration problems stop the batch before anything is claimed, so staged notices wait unchanged.
        $origin = $this->policy->origin();
        $this->mail->assertReady();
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
            $message = $this->notices->message($job, $origin);
            if ($message === null) {
                $this->transactions->run(fn () => $this->records->discard($id, (int) $job['version']));
                $result['discarded']++;
                continue;
            }
            $started = $this->transactions->run(fn (): bool => $this->records->beginSend(
                $id,
                (int) $job['version'],
                $this->clock->now()->getTimestamp(),
            ));
            if (!$started) {
                $result['waiting']++;
                continue;
            }
            $state = 'sent';
            try {
                $this->mail->send(
                    new EntityId($job['attempt_id']),
                    $message['recipient'],
                    $message['subject'],
                    $message['body'],
                );
            } catch (\Throwable) {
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
}
