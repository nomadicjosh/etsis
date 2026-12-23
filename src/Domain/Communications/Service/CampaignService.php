<?php

declare(strict_types=1);

namespace Domain\Communications\Service;

use DomainException;
use Domain\Audit\Repository\AuditTrail;
use Domain\Communications\Campaign;
use Domain\Communications\Enum\CampaignChannel;
use Domain\Communications\Enum\RecordRecipientSource;
use Domain\Communications\Enum\TemplateLibraryScope;
use Domain\Communications\Repository\CampaignRepository;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Throwable;

use function Codefy\Framework\Helpers\trans;

final readonly class CampaignService
{
    public function __construct(
        private CampaignRepository $repository,
        private MessageCipher $cipher,
        private MailTransport $transport,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private ?SmsCampaigns $sms = null,
    ) {
    }

    public function create(
        #[\SensitiveParameter] string $subject,
        #[\SensitiveParameter] string $body,
        CampaignChannel $channel = CampaignChannel::Email,
        ?EntityId $id = null,
    ): Campaign {
        return $this->createMessage($subject, $body, 'draft', $channel, $id);
    }

    public function createTemplate(
        #[\SensitiveParameter] string $subject,
        #[\SensitiveParameter] string $body,
        CampaignChannel $channel = CampaignChannel::Email,
        ?EntityId $id = null,
    ): Campaign {
        return $this->createMessage($subject, $body, 'template', $channel, $id);
    }

    private function createMessage(
        #[\SensitiveParameter] string $subject,
        #[\SensitiveParameter] string $body,
        string $status,
        CampaignChannel $channel,
        ?EntityId $id = null,
    ): Campaign {
        $actor = $this->authorize();
        $campaign = new Campaign(
            $id ?? EntityId::generate(),
            $actor,
            $this->encrypted($subject, $body, $channel),
            $status
        );
        $this->transactions->run(function () use ($campaign, $actor, $channel): void {
            $this->repository->add($campaign);
            $this->audit->record($actor, $campaign->status === 'template'
                ? 'campaign.template_created' : 'campaign.created', $campaign->id);
            $this->owned($campaign->id, $actor);
            if ($channel === CampaignChannel::Sms) {
                $this->smsAuthority($actor);
                $this->sms()->ready(json_decode(
                    $this->cipher->open($campaign->encryptedContent),
                    true,
                    flags: JSON_THROW_ON_ERROR
                ));
            }
        });

        return $campaign;
    }

    private function encrypted(
        #[\SensitiveParameter] string $subject,
        #[\SensitiveParameter] string $body,
        CampaignChannel $channel = CampaignChannel::Email,
    ): string {
        if (
            trim($subject) === '' || mb_strlen($subject) > 191 || preg_match('/[\x00-\x1F\x7F]/', $subject)
            || trim($body) === '' || strlen($body) > 100000 || str_contains($body, "\0")
        ) {
            throw new InvalidArgumentException('A valid subject and bounded text message are required.');
        }
        $content = ['subject' => $subject, 'body' => $body];
        if ($channel === CampaignChannel::Sms) {
            $this->smsAuthority();
            $content += $this->sms()->composition($body);
        }
        return $this->cipher->seal(json_encode($content, JSON_THROW_ON_ERROR));
    }

    public function edit(
        EntityId $id,
        #[\SensitiveParameter] string $subject,
        #[\SensitiveParameter] string $body,
        int $expectedVersion
    ): void {
        $actor = $this->authorize();
        $this->owned($id, $actor);
        $this->transactions->run(function () use ($id, $subject, $body, $expectedVersion, $actor): void {
            $this->repository->lock($id);
            $campaign = $this->owned($id, $actor);
            if (!in_array($campaign->status, ['draft', 'template'], true)) {
                throw new DomainException('Only a draft or active reusable template can be edited.');
            }
            if ($campaign->version !== $expectedVersion) {
                throw new ConcurrentModificationException('The campaign changed. Reload before editing.');
            }
            $content = json_decode($this->cipher->open($campaign->encryptedContent), true, flags: JSON_THROW_ON_ERROR);
            $encrypted = $this->encrypted($subject, $body, $this->channel($content));
            $this->repository->save(new Campaign(
                $id,
                $campaign->ownerUserId,
                $encrypted,
                $campaign->status,
                $expectedVersion + 1
            ), $expectedVersion);
            $this->audit->record($actor, $campaign->status === 'template'
                ? 'campaign.template_updated' : 'campaign.updated', $id);
            $this->owned($id, $actor);
            if ($this->channel($content) === CampaignChannel::Sms) {
                $this->smsAuthority($actor);
                $this->sms()->ready(json_decode($this->cipher->open($encrypted), true, flags: JSON_THROW_ON_ERROR));
            }
        });
    }

    /** Template subjects are decrypted for the bounded, authorized page; bodies stay out of list responses.
     * @return array{items:list<array{id:string,subject:string,version:int}>,next_after:?string}
     */
    public function templates(TemplateLibraryScope $scope = TemplateLibraryScope::Mine, ?EntityId $after = null): array
    {
        $actor = $this->authorize();
        if ($scope === TemplateLibraryScope::Review) {
            $this->authorizeTemplateReview($actor);
        }
        $rows = $this->repository->templates($actor, $scope, $after);
        $items = [];
        foreach (array_slice($rows, 0, 20) as $row) {
            if (
                ($scope->personal() && $row->ownerUserId->value !== $actor->value)
                || $row->status !== $scope->status()
            ) {
                throw new AccessDeniedException('Access denied.');
            }
            $content = json_decode($this->cipher->open($row->encryptedContent), true, flags: JSON_THROW_ON_ERROR);
            $items[] = ['id' => $row->id->value, 'subject' => $content['subject'], 'version' => $row->version];
        }
        $this->authorize($actor);
        if ($scope === TemplateLibraryScope::Review) {
            $this->authorizeTemplateReview($actor);
        }
        return ['items' => $items, 'next_after' => count($rows) > 20 ? $rows[19]->id->value : null];
    }

    public function draftFromTemplate(EntityId $id, int $expectedVersion, ?EntityId $draftId = null): Campaign
    {
        $actor = $this->authorize();
        $this->owned($id, $actor, allowShared: true);
        return $this->transactions->run(function () use ($id, $expectedVersion, $actor, $draftId): Campaign {
            $this->repository->lock($id);
            $template = $this->owned($id, $actor, allowShared: true);
            $this->templateVersion($template, $expectedVersion);
            if (!in_array($template->status, ['template', 'template_shared'], true)) {
                throw new DomainException('Use an active private or approved institutional template.');
            }
            // Copy encrypted composition only. No recipients, deliveries or later source edits follow it.
            $draft = new Campaign($draftId ?? EntityId::generate(), $actor, $template->encryptedContent);
            $this->repository->add($draft);
            $this->audit->record($actor, 'campaign.created_from_template', $draft->id);
            $this->owned($id, $actor, allowShared: true);
            $this->owned($draft->id, $actor);
            return $draft;
        });
    }

    public function retireTemplate(EntityId $id, int $expectedVersion, bool $retired): void
    {
        $actor = $this->authorize();
        $this->owned($id, $actor);
        $this->transactions->run(function () use ($id, $expectedVersion, $retired, $actor): void {
            $this->repository->lock($id);
            $template = $this->owned($id, $actor);
            $this->templateVersion($template, $expectedVersion);
            if (!$retired && in_array($template->status, ['template_review', 'template_shared'], true)) {
                throw new DomainException('Withdraw the template before returning to private editing.');
            }
            $next = $retired ? 'template_retired' : 'template';
            if ($template->status !== $next) {
                $this->repository->save($template->transition($next), $expectedVersion);
                $this->audit->record(
                    $actor,
                    $retired ? 'campaign.template_retired' : 'campaign.template_restored',
                    $id
                );
            }
            $this->owned($id, $actor);
        });
    }

    private function templateVersion(Campaign $template, int $expectedVersion): void
    {
        if (
            !in_array($template->status, Campaign::TEMPLATE_STATES, true)
            || $template->version !== $expectedVersion
        ) {
            throw new ConcurrentModificationException('The template changed. Reopen it before continuing.');
        }
    }

    public function reviewTemplate(EntityId $id, int $expectedVersion, string $action): void
    {
        $reviewer = in_array($action, ['approve', 'return'], true);
        $actor = $this->authorize();
        if ($reviewer) {
            $this->authorizeTemplateReview($actor);
        }
        $this->owned($id, $actor);
        $this->transactions->run(function () use ($id, $expectedVersion, $action, $reviewer, $actor): void {
            $this->repository->lock($id);
            if ($reviewer) {
                $this->authorizeTemplateReview($actor);
            }
            $template = $this->owned($id, $actor);
            $this->templateVersion($template, $expectedVersion);
            $expected = match ($action) {
                'submit' => ['template'],
                'withdraw' => ['template_review', 'template_shared'],
                'approve', 'return' => ['template_review'],
                default => throw new InvalidArgumentException('Choose a template review action.'),
            };
            if (!in_array($template->status, $expected, true)) {
                throw new ConcurrentModificationException('Reopen the template and review its current status.');
            }
            $next = match ($action) {
                'submit' => 'template_review',
                'approve' => 'template_shared',
                default => 'template',
            };
            $this->repository->save($template->transition($next), $expectedVersion);
            $this->audit->record($actor, 'campaign.template_' . $action, $id);
            $this->owned($id, $actor);
            if ($reviewer) {
                $this->authorizeTemplateReview($actor);
            }
        });
    }

    /**
     * @param list<EntityId> $recipients
     * @return list<EntityId>
     */
    public function queue(
        EntityId $id,
        array $recipients,
        int $expectedVersion,
        #[\SensitiveParameter] ?string $smsReview = null,
    ): array {
        $actor = $this->authorizeRecipients();
        $recipients = $this->uniqueRecipients($recipients);
        $this->owned($id, $actor);

        return $this->transactions->run(function () use (
            $id,
            $recipients,
            $actor,
            $expectedVersion,
            $smsReview
        ): array {
            $this->repository->lock($id);
            $campaign = $this->owned($id, $actor);
            $this->reviewable($campaign, $expectedVersion);
            $this->repository->audience($recipients);
            $content = json_decode($this->cipher->open($campaign->encryptedContent), true, flags: JSON_THROW_ON_ERROR);
            $deliveries = $this->repository->enqueue($id, $recipients);
            if ($this->channel($content) === CampaignChannel::Sms) {
                $this->smsAuthority($actor);
                $this->sms()->bind($id, $actor, $expectedVersion, $recipients, $deliveries, $content, $smsReview);
            }
            $this->repository->save($campaign->transition('queued'), $campaign->version);
            $this->audit->record($actor, 'campaign.queued', $id);
            $this->owned($id, $actor);
            $this->authorizeRecipients($actor);
            if ($this->channel($content) === CampaignChannel::Sms) {
                foreach ($recipients as $index => $recipient) {
                    $this->sms()->claim($deliveries[$index], $recipient, $content);
                }
                $this->smsAuthority($actor);
            }

            return $deliveries;
        });
    }

    /**
     * The delivery ids a queue request created, under the queue's own authorization; records nothing.
     *
     * @param list<EntityId> $recipients
     * @return list<EntityId>
     */
    public function queued(EntityId $id, array $recipients, int $expectedVersion): array
    {
        $actor = $this->authorizeRecipients();
        $recipients = $this->uniqueRecipients($recipients);
        return $this->transactions->run(function () use ($id, $recipients, $actor, $expectedVersion): array {
            $this->repository->lock($id);
            $campaign = $this->owned($id, $actor);
            if ($campaign->status === 'draft' && $campaign->version === $expectedVersion) {
                throw new RecordNotFoundException('Queued message not found.');
            }
            if (
                $campaign->status === 'draft' || $campaign->version <= $expectedVersion
                || in_array($campaign->status, Campaign::TEMPLATE_STATES, true)
            ) {
                throw new ConcurrentModificationException(
                    'The message changed. Reopen it and review the current draft and recipients.'
                );
            }
            $byRecipient = [];
            foreach ($this->repository->deliveries($id) as $row) {
                $byRecipient[(string) $row['recipient_user_id']] = new EntityId((string) $row['id']);
            }
            if (count($byRecipient) !== count($recipients)) {
                throw new ConcurrentModificationException(
                    'The message changed. Reopen it and review the current draft and recipients.'
                );
            }
            $deliveries = [];
            foreach ($recipients as $recipient) {
                $deliveries[] = $byRecipient[$recipient->value] ?? throw new ConcurrentModificationException(
                    'The message changed. Reopen it and review the current draft and recipients.'
                );
            }
            $this->owned($id, $actor);
            $this->authorizeRecipients($actor);
            return $deliveries;
        });
    }

    /**
     * A newly created message or template, under its owner's authorization; records nothing.
     *
     * @return array{id:string,status:string,version:int}
     */
    public function created(EntityId $id, string $status): array
    {
        $actor = $this->authorize();
        $campaign = $this->owned($id, $actor);
        if ($campaign->status !== $status || $campaign->version !== 0) {
            throw new ConcurrentModificationException('The message changed. Reopen it before continuing.');
        }
        $this->authorize($actor);
        return ['id' => $campaign->id->value, 'status' => $campaign->status, 'version' => $campaign->version];
    }

    /** @return array{items:list<array<string,string|null>>,next_after:?string} */
    public function recipientChoices(string $search, ?EntityId $after = null): array
    {
        $actor = $this->authorizeRecipients();
        if (
            !mb_check_encoding($search, 'UTF-8') || mb_strlen($search) > 80
            || preg_match('/[\x00-\x1f\x7f]/', $search)
        ) {
            throw new InvalidArgumentException('Search by name or institutional ID using up to 80 characters.');
        }
        $rows = trim($search) === '' ? [] : $this->repository->recipientChoices(trim($search), $after);
        $more = count($rows) > 50;
        $rows = array_slice($rows, 0, 50);
        $this->authorizeRecipients($actor);
        return ['items' => $rows, 'next_after' => $more ? $rows[49]['id'] : null];
    }

    /** Read-only resolution of a bounded student shortlist to current canonical person accounts.
     * @param list<EntityId> $students
     * @return array{items:list<array<string,string|null>>}
     */
    public function studentRecipients(array $students): array
    {
        $actor = $this->authorizeStudents();
        if (count($students) < 1 || count($students) > 25) {
            throw new ValidationException([['field' => 'students',
                'message' => 'Choose between one and 25 distinct students.']]);
        }
        $ids = array_map(static fn (EntityId $id): string => $id->value, $students);
        if (count(array_unique($ids)) !== count($ids)) {
            throw new ValidationException([['field' => 'students', 'message' => 'Choose each student only once.']]);
        }
        try {
            $people = $this->repository->studentAudience($students);
        } catch (DomainException) {
            $this->authorizeStudents($actor);
            throw new ValidationException([['field' => 'students',
                'message' => 'Every selected student needs an enabled linked account and a valid delivery address. '
                    . 'Review their person records before continuing.']]);
        }
        $this->authorizeStudents($actor);
        return ['items' => $people];
    }

    /** Resolve one source record without creating a draft, delivery, event or audit.
     * @return array{items:list<array<string,string|null>>}
     */
    public function recordRecipient(RecordRecipientSource $source, EntityId $record): array
    {
        $actor = $this->authorizeRecord($source);
        try {
            $recipient = $this->repository->recordAudience($source, $record);
        } catch (DomainException) {
            $this->authorizeRecord($source, $actor);
            throw new ValidationException([['field' => 'recipient',
                'message' => 'This record needs an enabled linked person account with a valid delivery address. '
                    . 'Review the person account before starting a message.']]);
        }
        $this->authorizeRecord($source, $actor);
        return ['items' => [$recipient]];
    }

    private function authorizeRecord(RecordRecipientSource $source, ?EntityId $expected = null): EntityId
    {
        $actor = $this->authorizeRecipients($expected);
        if ($this->access->requirePermission($source->permission())->value !== $actor->value) {
            throw new AccessDeniedException('Access denied.');
        }
        return $actor;
    }

    private function authorizeStudents(?EntityId $expected = null): EntityId
    {
        $actor = $this->authorizeRecipients($expected);
        if ($this->access->requirePermission('sis:student:read')->value !== $actor->value) {
            throw new AccessDeniedException('Access denied.');
        }
        return $actor;
    }

    /** Read-only review of the exact draft revision and complete selected audience.
     * @param list<EntityId> $recipients
     * @return array<string,mixed>
     */
    public function reviewRecipients(EntityId $id, array $recipients, int $expectedVersion): array
    {
        $actor = $this->authorizeRecipients();
        $campaign = $this->owned($id, $actor);
        $this->reviewable($campaign, $expectedVersion);
        $recipients = $this->uniqueRecipients($recipients);
        $people = $this->repository->audience($recipients);
        $content = json_decode($this->cipher->open($campaign->encryptedContent), true, flags: JSON_THROW_ON_ERROR);
        $sms = [];
        if ($this->channel($content) === CampaignChannel::Sms) {
            $this->smsAuthority($actor);
            $sms = ['channel' => 'sms', 'delivery_text' => $content['sms_text'],
                'sms_review' => $this->sms()->review($id, $actor, $expectedVersion, $recipients, $content)];
        }
        $this->reviewable($this->owned($id, $actor), $expectedVersion);
        $this->authorizeRecipients($actor);
        return $sms + ['subject' => $content['subject'], 'body' => $content['body'],
            'version' => $campaign->version, 'recipients' => $people];
    }

    private function reviewable(Campaign $campaign, int $expectedVersion): void
    {
        if ($campaign->status !== 'draft' || $campaign->version !== $expectedVersion) {
            throw new ConcurrentModificationException(
                'The message changed. Reopen it and review the current draft and recipients.'
            );
        }
    }

    /** @param list<EntityId> $recipients
     * @return list<EntityId>
     */
    private function uniqueRecipients(array $recipients): array
    {
        if (count($recipients) < 1 || count($recipients) > 500) {
            throw new InvalidArgumentException('Choose between one and 500 recipients.');
        }
        $unique = [];
        foreach ($recipients as $recipient) {
            $unique[$recipient->value] = $recipient;
        }
        return array_values($unique);
    }

    public function pause(EntityId $id, bool $pause): void
    {
        $actor = $this->authorize();
        $this->owned($id, $actor);
        $this->transactions->run(function () use ($id, $pause, $actor): void {
            $this->repository->lock($id);
            $campaign = $this->owned($id, $actor);
            $this->repository->save($campaign->transition($pause ? 'paused' : 'queued'), $campaign->version);
            $this->audit->record($actor, $pause ? 'campaign.paused' : 'campaign.resumed', $id);
            $this->owned($id, $actor);
        });
    }

    /** Protected queue state for connected workflows; never exposed as a browser payload. */
    public function deliveryState(EntityId $id, EntityId $actor): Campaign
    {
        return $this->owned($id, $actor);
    }

    /** Claim only the specified parent and delivery revisions. Uncertain sends are never retried. */
    public function dispatch(
        EntityId $deliveryId,
        EntityId $expectedCampaign,
        int $campaignVersion,
        int $deliveryVersion
    ): void {
        $actor = $this->authorize();
        $delivery = $this->repository->delivery($deliveryId);
        $campaignId = new EntityId($delivery['campaign_id']);
        if ($expectedCampaign->value !== $campaignId->value) {
            throw new ConcurrentModificationException('The reviewed delivery belongs to another message.');
        }
        $message = $this->owned($campaignId, $actor);
        $content = json_decode($this->cipher->open($message->encryptedContent), true, flags: JSON_THROW_ON_ERROR);
        $isSms = $this->channel($content) === CampaignChannel::Sms;
        if ($delivery['status'] === 'queued') {
            if ($isSms) {
                $this->smsAuthority($actor);
                $this->sms()->ready($content);
            } else {
                $this->transport->assertReady();
            }
        }
        $claimed = $this->transactions->run(function () use (
            $campaignId,
            $deliveryId,
            $actor,
            $campaignVersion,
            $deliveryVersion,
            $isSms,
            $content,
        ): ?array {
            $this->repository->lock($campaignId);
            $campaign = $this->owned($campaignId, $actor);
            $delivery = $this->repository->delivery($deliveryId);
            if ($delivery['status'] !== 'queued' || $delivery['disposition'] !== null) {
                return null;
            }
            if (
                $campaign->version !== $campaignVersion || $delivery['version'] !== $deliveryVersion
            ) {
                throw new ConcurrentModificationException('Review the message batch again before sending.');
            }
            if ($campaign->status !== 'queued') {
                throw new DomainException('The campaign is not queued.');
            }
            // Known recipient problems stop before a claim, without creating an uncertain-send state.
            $address = $this->repository->recipient(new EntityId($delivery['recipient_user_id']));
            if ($isSms) {
                $this->smsAuthority($actor);
                $this->sms()->claim($deliveryId, new EntityId($delivery['recipient_user_id']), $content);
            }
            $this->repository->transitionDelivery($deliveryId, 'sending', $delivery['version']);
            $this->owned($campaignId, $actor);

            return $delivery + ['address' => $address];
        });
        if ($claimed === null) {
            return;
        }
        try {
            $campaign = $this->repository->get($campaignId);
            $content = json_decode($this->cipher->open($campaign->encryptedContent), true, flags: JSON_THROW_ON_ERROR);
            if ($isSms) {
                $this->smsAuthority($actor);
                $this->sms()->send($deliveryId, new EntityId($claimed['recipient_user_id']), $content);
            } else {
                $this->transport->send($deliveryId, $claimed['address'], $content['subject'], $content['body']);
            }
        } catch (Throwable) {
            $this->repository->transitionDelivery($deliveryId, 'needs_review', $claimed['version'] + 1);
            throw new DomainException('Delivery could not be confirmed and requires reconciliation.');
        }
        // Record an already attempted external effect even if access changes during transport.
        $this->transactions->run(function () use ($campaignId, $deliveryId, $claimed, $actor): void {
            $this->repository->lock($campaignId);
            $this->repository->transitionDelivery($deliveryId, 'sent', $claimed['version'] + 1);
            $this->audit->record($actor, 'message.sent', $deliveryId);
            $campaign = $this->repository->get($campaignId);
            if ($campaign->status === 'queued' && $this->repository->allFinished($campaignId)) {
                $this->repository->save($campaign->transition('completed'), $campaign->version);
            }
        });
    }

    /** @return array{id:string,status:string,subject:string,body:string,version:int,can_dispatch:bool,is_owner:bool} */
    public function show(EntityId $id): array
    {
        $actor = $this->authorize();
        $campaign = $this->owned($id, $actor, allowShared: true);
        /** @var array{subject: string, body: string} $content */
        $content = json_decode($this->cipher->open($campaign->encryptedContent), true, flags: JSON_THROW_ON_ERROR);

        $ready = !in_array($campaign->status, Campaign::TEMPLATE_STATES, true);
        if ($ready) {
            try {
                if ($this->channel($content) === CampaignChannel::Sms) {
                    $this->smsAuthority($actor);
                    $this->sms()->ready($content);
                } else {
                    $this->transport->assertReady();
                }
            } catch (DomainException | AccessDeniedException) {
                $ready = false;
            }
        }
        $receipts = [];
        if (
            $this->channel($content) === CampaignChannel::Sms
            && !in_array($campaign->status, ['draft', ...Campaign::TEMPLATE_STATES], true)
        ) {
            $receipts = $this->sms()->statuses(array_column($this->repository->deliveries($id), 'id'));
        }
        $this->owned($id, $actor, allowShared: true);

        return ['id' => $id->value, 'status' => $campaign->status, 'can_dispatch' => $ready,
            'subject' => $content['subject'], 'body' => $content['body'], 'version' => $campaign->version,
            'is_owner' => $campaign->ownerUserId->value === $actor->value,
            'channel' => $this->channel($content)->value,
            'sms_receipts' => $receipts,
            'delivery_text' => $content['sms_text'] ?? $content['body']];
    }

    public function smsPolicy(): array
    {
        $actor = $this->smsAuthority();
        $result = $this->sms()->policy();
        $this->smsAuthority($actor);
        return $result;
    }

    private function channel(array $content): CampaignChannel
    {
        return CampaignChannel::tryFrom($content['channel'] ?? 'email')
        ?? throw new DomainException(trans('The message delivery channel is unavailable.'));
    }

    private function sms(): SmsCampaigns
    {
        return $this->sms ?? throw new DomainException(trans('Text messaging is unavailable.'));
    }

    private function smsAuthority(?EntityId $expected = null): EntityId
    {
        $actor = $this->authorize($expected);
        if ($this->access->requirePermission('sis:communications:sms:send')->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        return $actor;
    }

    private function owned(EntityId $id, EntityId $actor, bool $allowShared = false): Campaign
    {
        $this->authorize($actor);
        $campaign = $this->repository->get($id);
        if (
            !($allowShared && $campaign->status === 'template_shared')
            && $this->access->requireOwnerOrPermission($campaign->ownerUserId, 'sis:communications:admin')->value
                !== $actor->value
        ) {
            throw new AccessDeniedException('Access denied.');
        }
        $this->authorize($actor);

        return $campaign;
    }

    private function authorizeTemplateReview(EntityId $actor): void
    {
        $this->authorize($actor);
        if ($this->access->requirePermission('sis:communications:admin')->value !== $actor->value) {
            throw new AccessDeniedException('Communications administration permission is required.');
        }
    }

    private function authorize(?EntityId $expected = null): EntityId
    {
        $actor = $this->access->requirePermission('sis:communications:manage');
        if ($expected !== null && $actor->value !== $expected->value) {
            throw new AccessDeniedException('Access denied.');
        }
        return $actor;
    }

    private function authorizeRecipients(?EntityId $expected = null): EntityId
    {
        $actor = $this->authorize($expected);
        if ($this->access->requirePermission('sis:person:manage')->value !== $actor->value) {
            throw new AccessDeniedException('Access denied.');
        }
        return $actor;
    }
}
