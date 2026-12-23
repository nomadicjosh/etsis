<?php

declare(strict_types=1);

namespace Domain\User\Service;

use Domain\Shared\Exception\RecordNotFoundException;

use function Codefy\Framework\Helpers\trans;

/**
 * Request-scoped, in-memory, take-once slots for sealed sign-in results. A completed sign-in's session cookie is
 * stored only as a hash, so it cannot be read back from storage; the command leaves it here sealed under the
 * controller's secret and the read-back takes it. Nothing is persisted, queued or logged.
 */
final class InstitutionalSignInHandoff
{
    private const int LIMIT = 8;

    /** @var array<string, string> */
    private array $slots = [];

    public function deposit(string $secretHash, #[\SensitiveParameter] string $sealed): void
    {
        unset($this->slots[$secretHash]);
        $this->slots[$secretHash] = $sealed;
        while (count($this->slots) > self::LIMIT) {
            unset($this->slots[array_key_first($this->slots)]);
        }
    }

    public function take(string $secretHash): string
    {
        $sealed = $this->slots[$secretHash] ?? null;
        unset($this->slots[$secretHash]);
        if ($sealed === null) {
            throw new RecordNotFoundException(trans("No completed institutional sign-in matches this request."));
        }
        return $sealed;
    }

    public function __debugInfo(): array
    {
        return ['institutional_sign_in_handoff' => '[protected]'];
    }
}
