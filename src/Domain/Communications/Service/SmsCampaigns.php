<?php

declare(strict_types=1);

namespace Domain\Communications\Service;

use Domain\Communications\Repository\SmsRepository;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** CampaignService owns actor authorization; this component pins consent and performs no automatic retry. */
final readonly class SmsCampaigns
{
    public function __construct(
        private SmsRepository $records,
        private SmsSettingsService $settings,
        private SmsGateway $gateway,
        private MessageCipher $cipher,
        private UnitOfWork $transactions,
        private Clock $clock,
    ) {
    }

    public function composition(#[\SensitiveParameter] string $body): array
    {
        $config = $this->settings->ready();
        $text = $config['sender_label'] . ': ' . trim($body) . ' ' . trans('Reply STOP to opt out.');
        if (
            !mb_check_encoding($text, 'UTF-8')
            || strlen(mb_convert_encoding($text, 'UTF-16BE', 'UTF-8')) > 320
        ) {
            throw new \InvalidArgumentException(trans(
                'Keep the complete text, including institution and opt-out wording, within 160 text units.'
            ));
        }
        return ['channel' => 'sms', 'sms_context' => $this->settings->context($config), 'sms_text' => $text];
    }

    public function policy(): array
    {
        $config = $this->settings->ready();
        return ['sender_label' => $config['sender_label'], 'suffix' => trans('Reply STOP to opt out.'),
            'maximum_units' => 160];
    }

    public function ready(#[\SensitiveParameter] array $content, bool $lock = false): array
    {
        $config = $this->settings->ready($lock);
        if (
            ($content['sms_context'] ?? null) !== $this->settings->context($config)
            || !is_string($content['sms_text'] ?? null)
            || !mb_check_encoding($content['sms_text'], 'UTF-8')
            || strlen(mb_convert_encoding($content['sms_text'], 'UTF-16BE', 'UTF-8')) > 320
        ) {
            throw new \DomainException(trans('Text-messaging settings changed. Edit and review this draft again.'));
        }
        // Keep the exact reviewed language and wording when a server worker uses another locale.
        return $config;
    }

    private function recipient(EntityId $user, #[\SensitiveParameter] array $config, bool $lock = false): array
    {
        $person = $this->records->personForUser($user);
        if ($lock) {
            $this->records->lockPerson($person);
        }
        $row = $this->records->preference($person);
        $proof = $row === null || $row['protected_data'] === null ? [] : $this->settings->open($row['protected_data']);
        if (
            $this->records->owner($person)->value !== $user->value || $row === null
            || $row['owner_user_id'] !== $user->value || $row['state'] !== 'verified'
            || (int) $row['blocked'] !== 0 || $row['consent_id'] === null
            || ($proof['expires'] ?? 0) <= $this->clock->now()->getTimestamp()
            || ($proof['context'] ?? null) !== $this->settings->context($config)
            || ($proof['policy'] ?? null) !== SmsPreferencesService::CONSENT_POLICY
            || !is_string($proof['phone'] ?? null)
            || $row['phone_key'] !== $this->settings->phoneKey($proof['phone'], $config)
        ) {
            throw new \DomainException(trans(
                'Every text recipient must have current verified mobile consent. Review their notification '
                . 'settings.'
            ));
        }
        return ['row' => $row, 'proof' => $proof];
    }

    private function audience(array $users, array $config, bool $lock = false): array
    {
        if (count($users) < 1 || count($users) > 25) {
            throw new \InvalidArgumentException(trans('Choose between one and 25 text recipients.'));
        }
        $proofs = [];
        $ordered = $users;
        usort($ordered, static fn (EntityId $a, EntityId $b): int => strcmp($a->value, $b->value));
        foreach ($ordered as $user) {
            $row = $this->recipient($user, $config, $lock)['row'];
            $proofs[$user->value] = $row['consent_id'];
        }
        return $proofs;
    }

    public function review(EntityId $campaign, EntityId $actor, int $version, array $users, array $content): string
    {
        $config = $this->ready($content);
        return $this->cipher->seal(json_encode([
            'kind' => 'sms-audience', 'campaign' => $campaign->value, 'actor' => $actor->value,
            'version' => $version, 'context' => $this->settings->context($config),
            'audience' => $this->audience($users, $config),
            'expires' => $this->clock->now()->getTimestamp() + 1200,
        ], JSON_THROW_ON_ERROR));
    }

    /** Caller holds the campaign lock; settings then person locks match consent mutation order. */
    public function bind(
        EntityId $campaign,
        EntityId $actor,
        int $version,
        array $users,
        array $deliveries,
        array $content,
        #[\SensitiveParameter] ?string $token,
    ): void {
        $config = $this->ready($content, true);
        $proof = $token === null ? [] : $this->settings->open($token);
        $audience = $this->audience($users, $config, true);
        if (
            ($proof['kind'] ?? null) !== 'sms-audience' || ($proof['campaign'] ?? null) !== $campaign->value
            || ($proof['actor'] ?? null) !== $actor->value || ($proof['version'] ?? null) !== $version
            || ($proof['context'] ?? null) !== $this->settings->context($config)
            || ($proof['expires'] ?? 0) <= $this->clock->now()->getTimestamp()
            || ($proof['audience'] ?? null) !== $audience || count($deliveries) !== count($users)
        ) {
            throw new ConcurrentModificationException(trans(
                'The text audience changed or expired. Review recipients again.'
            ));
        }
        foreach ($users as $index => $user) {
            $recipient = $this->recipient($user, $config);
            $row = $recipient['row'];
            $consent = array_intersect_key($recipient['proof'], array_flip([
                'context', 'expires', 'consented_at', 'policy', 'verification_sid',
            ])) + ['person_id' => $row['id'], 'owner_user_id' => $user->value];
            $this->records->bind(['id' => $deliveries[$index]->value, 'consent_id' => $row['consent_id'],
                'phone_key' => $row['phone_key'], 'context_hash' => $proof['context'],
                'version' => 0, 'state' => 'queued',
                'protected_data' => $this->cipher->seal(json_encode(['consent' => $consent], JSON_THROW_ON_ERROR))]);
        }
    }

    public function claim(EntityId $delivery, EntityId $user, array $content): array
    {
        $config = $this->ready($content, true);
        $recipient = $this->recipient($user, $config, true);
        $binding = $this->records->delivery($delivery);
        if (
            $binding === null || $binding['consent_id'] !== $recipient['row']['consent_id']
            || $binding['phone_key'] !== $recipient['row']['phone_key']
            || $binding['context_hash'] !== $this->settings->context($config)
            || $binding['state'] !== 'queued'
        ) {
            throw new \DomainException(trans('This queued text needs its original current recipient consent.'));
        }
        return ['config' => $config, 'phone' => $recipient['proof']['phone']];
    }

    public function send(EntityId $delivery, EntityId $user, array $content): void
    {
        $prepared = $this->transactions->run(fn (): array => $this->claim($delivery, $user, $content));
        $sid = $this->gateway->send(
            $prepared['config'],
            $prepared['phone'],
            $content['sms_text'],
            $this->settings->callback('status', $delivery)
        );
        $this->transactions->run(function () use ($delivery, $sid): void {
            $this->records->settings(true);
            $row = $this->records->delivery($delivery);
            if ($row === null) {
                throw new \DomainException(trans('The text delivery receipt is unavailable.'));
            }
            $data = $row['protected_data'] === null ? [] : $this->settings->open($row['protected_data']);
            if (isset($data['sid']) && $data['sid'] !== $sid) {
                throw new \DomainException(trans('The text delivery receipt needs institutional review.'));
            }
            $this->records->saveDelivery(['id' => $delivery->value,
                'version' => (int) $row['version'] + 1,
                'state' => $row['state'] === 'queued' ? 'accepted' : $row['state'],
                'protected_data' => $this->cipher->seal(json_encode($data + ['sid' => $sid], JSON_THROW_ON_ERROR)),
            ], (int) $row['version']);
        });
    }

    public function status(EntityId $delivery): ?string
    {
        return $this->records->delivery($delivery)['state'] ?? null;
    }

    /** The caller has authorized this campaign and obtained its bounded delivery identities. */
    public function statuses(array $ids): array
    {
        $states = [];
        foreach ($this->records->deliveryStates($ids) as $row) {
            $data = $row['protected_data'] === null ? [] : $this->settings->open($row['protected_data']);
            $states[$row['id']] = ($data['conflict'] ?? false) ? 'needs_review' : $row['state'];
        }
        return $states;
    }
}
