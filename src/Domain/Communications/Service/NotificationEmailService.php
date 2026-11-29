<?php

declare(strict_types=1);

namespace Domain\Communications\Service;

use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Communications\Repository\NotificationEmailRepository;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use Domain\User\Service\EmailVerificationPolicy;
use Domain\User\Service\VerifiedEmailRecipient;

use function Codefy\Framework\Helpers\trans;

/** Current owner consent, disposable work and generic notices; no delivery history or academic decisions. */
final readonly class NotificationEmailService
{
    public function __construct(
        private NotificationEmailRepository $records,
        private AdmissionsRepository $people,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private MessageCipher $cipher,
        private VerifiedEmailRecipient $verification,
        private EmailVerificationPolicy $policy,
        private Clock $clock,
    ) {
    }

    private function authorize(EntityId $person, EntityId $actor): EntityId
    {
        $owner = $this->people->person($person)->ownerUserId;
        if (
            $owner === null || $this->access->authenticatedUserId()->value !== $actor->value
            || $this->access->requireOwnerOrPermission($owner, 'sis:person:manage')->value !== $actor->value
        ) {
            throw new AccessDeniedException();
        }
        return $owner;
    }

    private function scoped(EntityId $person, \Closure $operation): array
    {
        $actor = $this->access->authenticatedUserId();
        return $this->transactions->run(function () use ($person, $actor, $operation): array {
            $this->people->lockPerson($person);
            $owner = $this->authorize($person, $actor);
            $result = $operation($owner, $actor);
            if ($this->authorize($person, $actor)->value !== $owner->value) {
                throw new AccessDeniedException();
            }
            return $result;
        });
    }

    public function view(EntityId $person, ?EntityId $after = null): array
    {
        return $this->scoped($person, fn (EntityId $owner, EntityId $actor): array =>
            $this->viewFor($person, $owner, $actor, $after));
    }

    private function viewFor(EntityId $person, EntityId $owner, EntityId $actor, ?EntityId $after = null): array
    {
        $row = $this->records->preferences($person);
        $own = $owner->value === $actor->value;
        $verified = $own ? $this->verification->verifiedRecipient($owner, $person) : null;
        $enabled = $row !== null && (int) $row['enabled'] === 1 && $row['owner_user_id'] === $owner->value;
        $jobs = $own ? $this->records->jobs($person, $owner, $after) : [];
        $more = count($jobs) > 20;
        $jobs = array_slice($jobs, 0, 20);
        return [
            'version' => (int) ($row['version'] ?? 0), 'own' => $own, 'enabled' => $enabled,
            'current' => $own && $enabled && $verified !== null && $this->matches($row, $verified),
            'verified' => $verified !== null,
            'available' => $this->policy->deliveryEnabled(),
            'verification_url' => $own ? $this->policy->origin() . '/portal/verify-email/' : null,
            'jobs' => array_map(static fn (array $job): array => [
                'id' => $job['id'], 'version' => (int) $job['version'], 'state' => $job['state'],
            ], $jobs),
            'next' => $more ? $jobs[19]['id'] : null,
        ];
    }

    public function save(EntityId $person, int $version, bool $enabled): array
    {
        return $this->scoped($person, function (
            EntityId $owner,
            EntityId $actor
        ) use (
            $person,
            $version,
            $enabled,
        ): array {
            $row = $this->records->preferences($person);
            if ((int) ($row['version'] ?? 0) !== $version) {
                throw new ConcurrentModificationException(trans('Email preferences changed. Reload before saving.'));
            }
            $source = null;
            if ($enabled) {
                if ($actor->value !== $owner->value) {
                    throw new AccessDeniedException();
                }
                $source = $this->verification->verifiedRecipient($owner, $person);
                if ($source === null || !$this->policy->deliveryEnabled()) {
                    throw new \DomainException(trans('Verify your current email before enabling notification emails.'));
                }
            }
            $same = $row !== null && $row['owner_user_id'] === $owner->value
                && (bool) $row['enabled'] === $enabled
                && (!$enabled || $this->matches($row, $source));
            if (!$same && ($row !== null || $enabled)) {
                $values = [
                    'owner_user_id' => $owner->value, 'enabled' => (int) $enabled,
                    'sealed_binding' => $enabled ? $this->cipher->seal(json_encode(
                        $this->binding($source),
                        JSON_THROW_ON_ERROR,
                    )) : null,
                ];
                $this->records->savePreferences($person, $version, $values);
                $this->records->clear($person);
                $this->audit->record($actor, 'person.notification_email_preferences_updated', $person);
                $saved = $this->records->preferences($person);
                if (
                    $saved === null || (int) $saved['version'] !== $version + 1
                    || $saved['owner_user_id'] !== $values['owner_user_id']
                    || (int) $saved['enabled'] !== $values['enabled']
                    || $saved['sealed_binding'] !== $values['sealed_binding']
                    || ($enabled && ($this->verification->verifiedRecipient($owner, $person) !== $source
                        || !$this->policy->deliveryEnabled()))
                ) {
                    throw new ConcurrentModificationException();
                }
            }
            return $this->viewFor($person, $owner, $actor);
        });
    }

    public function manage(
        EntityId $person,
        EntityId $job,
        int $version,
        bool $retry,
        bool $acknowledgeDuplicate,
    ): array {
        return $this->scoped($person, function (
            EntityId $owner,
            EntityId $actor
        ) use (
            $person,
            $job,
            $version,
            $retry,
            $acknowledgeDuplicate,
        ): array {
            if ($owner->value !== $actor->value) {
                throw new AccessDeniedException();
            }
            $row = $this->records->job($job);
            if (
                $row === null || $row['person_id'] !== $person->value
                || $row['owner_user_id'] !== $owner->value
            ) {
                throw new AccessDeniedException();
            }
            if ((int) $row['version'] !== $version) {
                throw new ConcurrentModificationException();
            }
            if ($retry) {
                if (!$acknowledgeDuplicate || $row['state'] !== 'uncertain' || $this->recipient($row) === null) {
                    throw new \DomainException(trans(
                        'Review the delivery and acknowledge the duplicate risk before retrying.',
                    ));
                }
                $this->records->retry($job, $version, $this->clock->now()->getTimestamp());
            } else {
                $this->records->remove($job, $version);
            }
            return $this->viewFor($person, $owner, $actor);
        });
    }

    /** Internal worker preflight, inside a short transaction; never return this value to HTTP or logs. */
    public function recipient(array $job): ?array
    {
        if (!$this->policy->deliveryEnabled()) {
            return null;
        }
        $person = new EntityId($job['person_id']);
        $owner = new EntityId($job['owner_user_id']);
        try {
            $this->people->lockPerson($person);
            $currentOwner = $this->people->person($person)->ownerUserId?->value;
        } catch (\Domain\Shared\Exception\RecordNotFoundException) {
            return null;
        }
        if ($currentOwner !== $owner->value) {
            return null;
        }
        $row = $this->records->preferences($person);
        if (
            $row === null || (int) $row['enabled'] !== 1 || $row['owner_user_id'] !== $owner->value
            || (int) $row['version'] !== (int) $job['consent_version']
        ) {
            return null;
        }
        $source = $this->verification->verifiedRecipient($owner, $person);
        return $source !== null && $this->matches($row, $source) && $this->records->source($job) !== null
        ? ['recipient' => $source['email'], 'origin' => $this->policy->origin()] : null;
    }

    private function binding(#[\SensitiveParameter] array $source): array
    {
        return ['purpose' => 'notification.email.consent', 'user_id' => $source['user_id'],
            'person_id' => $source['person_id'], 'email_revision' => $source['email_revision'],
            'email_hash' => hash('sha256', $source['email'])];
    }

    private function matches(array $row, #[\SensitiveParameter] array $source): bool
    {
        return is_string($row['sealed_binding']) && json_decode(
            $this->cipher->open($row['sealed_binding']),
            true,
            flags: JSON_THROW_ON_ERROR,
        ) === $this->binding($source);
    }
}
