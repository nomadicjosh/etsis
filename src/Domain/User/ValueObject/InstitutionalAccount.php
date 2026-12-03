<?php

declare(strict_types=1);

namespace Domain\User\ValueObject;

use Domain\Shared\ValueObject\EntityId;

/** Current SIS authorization context. It neither identifies a provider subject nor establishes a session. */
final readonly class InstitutionalAccount implements \JsonSerializable
{
    public function __construct(
        public EntityId $user,
        public EntityId $person,
        #[\SensitiveParameter] public string $email,
        public bool $signInEnabled,
        public array $roles,
        public bool $hasOwnStudentRecord,
        #[\SensitiveParameter] public string $revision,
    ) {
        if (
            $email !== strtolower($email) || strlen($email) > 191
            || filter_var($email, FILTER_VALIDATE_EMAIL) === false
            || preg_match('/^[a-f0-9]{64}$/D', $revision) !== 1
        ) {
            throw new \InvalidArgumentException('A current institutional account is required.');
        }
    }

    public function eligible(InstitutionalSsoAudience $audience): bool
    {
        return $audience->permits($this->roles, $this->hasOwnStudentRecord, $this->signInEnabled);
    }

    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }

    public function __debugInfo(): array
    {
        return ['institutional_account' => '[protected]'];
    }
}
