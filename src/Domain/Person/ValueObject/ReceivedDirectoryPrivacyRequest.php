<?php

declare(strict_types=1);

namespace Domain\Person\ValueObject;

use DateTimeImmutable;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** A verified institutional receipt or a reasoned void; never a replacement for the retained evidence. */
final readonly class ReceivedDirectoryPrivacyRequest implements \JsonSerializable
{
    public function __construct(
        public EntityId $person,
        public EntityId $student,
        public EntityId $operation,
        public int $identityVersion,
        public int $version,
        public string $revision,
        public string $action,
        public ?string $receivedOn,
        public ?EntityId $target,
        public string $method,
        #[\SensitiveParameter] public string $evidenceReference,
        #[\SensitiveParameter] public string $policyReference,
        #[\SensitiveParameter] public string $reason,
        bool $verified,
        public ?EntityId $legacyRestriction = null,
        public ?string $legacyRestrictionRevision = null,
    ) {
        $hold = in_array($action, ['hold_verified', 'hold_voided'], true);
        $date = $receivedOn === null ? null : DateTimeImmutable::createFromFormat('!Y-m-d', $receivedOn);
        if (
            !$verified || $identityVersion < 0 || $identityVersion > 2147483647 || $version < 0 || $version >= 2000
            || preg_match('/^[a-f0-9]{64}$/D', $revision) !== 1
            || !in_array($action, ['requested', 'rescinded', 'voided', 'hold_verified', 'hold_voided'], true)
            || ($legacyRestriction !== null && $action === 'voided')
            || ($legacyRestriction === null && $hold)
            || ($legacyRestrictionRevision !== null && (!$hold
                || preg_match('/^[a-f0-9]{64}$/D', $legacyRestrictionRevision) !== 1))
            || !in_array($method, ['paper', 'secure_message', 'verified_email', 'institution_record'], true)
            || (in_array($action, ['voided', 'hold_voided'], true) ? ($receivedOn !== null || $target === null)
                : ($target !== null || $date === null || $date === false || $date->format('Y-m-d') !== $receivedOn))
        ) {
            throw new ValidationException([['field' => 'verified', 'message' => trans(
                'Verify the actual request or correction evidence and select valid receipt details.'
            )]]);
        }
        foreach (
            ['evidence_reference' => $evidenceReference, 'policy_reference' => $policyReference,
            'reason' => $reason] as $key => $value
        ) {
            if (
                trim($value) !== $value || $value === '' || !mb_check_encoding($value, 'UTF-8')
                || mb_strlen($value) > ($key === 'reason' ? 1000 : 200)
                || preg_match($key === 'reason' ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/'
                    : '/[\x00-\x1F\x7F]/', $value)
            ) {
                throw new ValidationException([['field' => $key, 'message' => trans(
                    'Enter bounded evidence and policy references and a reason, without document contents.'
                )]]);
            }
        }
    }

    /** @return array<string,mixed> Explicit normalized input for a private review. */
    public function fields(): array
    {
        return ['person_id' => $this->person->value, 'student_id' => $this->student->value,
            'operation_id' => $this->operation->value, 'identity_version' => $this->identityVersion,
            'version' => $this->version, 'revision' => $this->revision, 'action' => $this->action,
            'received_on' => $this->receivedOn, 'target_operation_id' => $this->target?->value,
            'method' => $this->method, 'evidence_reference' => $this->evidenceReference,
            'policy_reference' => $this->policyReference, 'reason' => $this->reason, 'verified' => true,
            ...($this->legacyRestriction === null ? [] : ['legacy_restriction_id' => $this->legacyRestriction->value]),
            ...($this->legacyRestrictionRevision === null ? [] : [
                'legacy_restriction_revision' => $this->legacyRestrictionRevision,
            ])];
    }

    public static function from(#[\SensitiveParameter] array $data): self
    {
        return new self(
            new EntityId($data['person_id']),
            new EntityId($data['student_id']),
            new EntityId($data['operation_id']),
            $data['identity_version'],
            $data['version'],
            $data['revision'],
            $data['action'],
            $data['received_on'],
            $data['target_operation_id'] === null ? null : new EntityId($data['target_operation_id']),
            $data['method'],
            $data['evidence_reference'],
            $data['policy_reference'],
            $data['reason'],
            $data['verified'],
            isset($data['legacy_restriction_id']) ? new EntityId($data['legacy_restriction_id']) : null,
            $data['legacy_restriction_revision'] ?? null,
        );
    }

    public function intent(EntityId $actor, EntityId $owner): string
    {
        return hash('sha256', json_encode([$actor->value, $owner->value, $this->fields()], JSON_THROW_ON_ERROR));
    }

    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }

    public function __debugInfo(): array
    {
        return ['directory_request' => '[protected]'];
    }
}
