<?php

declare(strict_types=1);

namespace Domain\Communications\Service;

use Domain\Communications\Repository\NotificationEmailRepository;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Service\EmailVerificationPolicy;

use function Codefy\Framework\Helpers\trans;

/** SMTP cannot promise exactly-once delivery. Ambiguous handoffs require deliberate owner retry. */
final readonly class NotificationEmailWorker
{
    public function __construct(
        private NotificationEmailRepository $records,
        private NotificationEmailService $consent,
        private MailTransport $mail,
        private UnitOfWork $transactions,
        private Clock $clock,
        private EmailVerificationPolicy $policy,
        private ?\Domain\Shared\Service\InstitutionIdentity $institution = null,
    ) {
    }

    public function run(int $limit = 1): array
    {
        if ($limit < 1 || $limit > 5) {
            throw new \InvalidArgumentException();
        }
        $result = ['examined' => 0, 'sent' => 0, 'uncertain' => 0, 'cancelled' => 0, 'waiting' => 0];
        if (!$this->policy->deliveryEnabled()) {
            return $result;
        }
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
            try {
                $message = $this->transactions->run(function () use ($id, $job): ?array {
                    $message = $this->consent->recipient($job);
                    if ($message === null) {
                        $this->records->remove($id, (int) $job['version']);
                        return null;
                    }
                    if (!$this->records->beginSend($id, (int) $job['version'], $this->clock->now()->getTimestamp())) {
                        return null;
                    }
                    if ($this->consent->recipient($job) !== $message) {
                        throw new \Domain\Shared\Exception\ConcurrentModificationException();
                    }
                    return $message;
                });
            } catch (\Throwable) {
                // No external handoff began. Leave the checking lease for a bounded later preflight.
                $result['waiting']++;
                continue;
            }
            if ($message === null) {
                $result['cancelled']++;
                continue;
            }
            $state = 'sent';
            try {
                $this->mail->send(
                    new EntityId($job['attempt_id']),
                    $message['recipient'],
                    ...$this->wording($message['origin']),
                );
            } catch (\Throwable) {
                $state = 'uncertain';
            }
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
     * Subject and body, naming the institution when one is saved. The name is single-line plain text.
     *
     * @return array{0: string, 1: string}
     */
    private function wording(string $origin): array
    {
        $institution = $this->institution?->name();
        if ($institution === null) {
            return [
                trans('A new campus update is available'),
                trans('Sign in to your campus account to review your notifications.') . "\n\n" . $origin . '/portal/',
            ];
        }
        $fill = static fn(string $text): string => strtr($text, ['{institution}' => $institution]);
        return [
            $fill(trans('A new {institution} update is available')),
            $fill(trans('Sign in to your {institution} account to review your notifications.'))
                . "\n\n" . $origin . '/portal/',
        ];
    }
}
