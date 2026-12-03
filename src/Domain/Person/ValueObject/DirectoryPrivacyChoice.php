<?php

declare(strict_types=1);

namespace Domain\Person\ValueObject;

use Domain\Shared\Exception\ValidationException;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** Explicit owner input; neither account identity nor effective time comes from the browser. */
final readonly class DirectoryPrivacyChoice
{
    public function __construct(
        public EntityId $person,
        public EntityId $student,
        public EntityId $operation,
        public int $identityVersion,
        public int $version,
        public string $legacyRevision,
        public string $action,
        bool $confirmed,
    ) {
        if (
            $identityVersion < 0 || $identityVersion > 2147483647 || $version < 0 || $version >= 2000
            || preg_match('/^[a-f0-9]{64}$/D', $legacyRevision) !== 1
            || !in_array($action, ['requested', 'rescinded'], true) || !$confirmed
        ) {
            throw new ValidationException([['field' => 'confirmed', 'message' => trans(
                'Read the directory-privacy explanation and explicitly confirm your choice.'
            )]]);
        }
    }

    public function intent(EntityId $owner): string
    {
        return hash('sha256', json_encode([
            $this->person->value, $this->student->value, $owner->value, $this->operation->value,
            $this->identityVersion, $this->version, $this->legacyRevision, $this->action,
        ], JSON_THROW_ON_ERROR));
    }
}
