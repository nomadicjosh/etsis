<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use JsonSerializable;
use LogicException;

use function Codefy\Framework\Helpers\trans;

/** Private immutable wire bytes. Operational jobs carry only the internal file ID. */
final readonly class FederalFile implements JsonSerializable
{
    public const int MAX_BYTES = 2097152;

    public function __construct(
        public EntityId $id,
        public string $protocol,
        public string $direction,
        public string $messageClass,
        public string $mailbox,
        public string $externalId,
        #[\SensitiveParameter] private string $bytes,
    ) {
        if (
            preg_match('/^[a-z][a-z0-9.-]{0,31}$/D', $protocol) !== 1 ||
            !in_array($direction, ["outbound", "inbound"], true) ||
            preg_match('/^[A-Z0-9]{8}$/D', $messageClass) !== 1 ||
            preg_match('/^TG[0-9]{5}$/D', $mailbox) !== 1 ||
            preg_match('/^[A-Za-z0-9:._-]{1,80}$/D', $externalId) !== 1 ||
            $bytes === "" ||
            strlen($bytes) > self::MAX_BYTES
        ) {
            throw new InvalidArgumentException(
                trans(
                    "The protected federal file is invalid or exceeds its allowance.",
                ),
            );
        }
    }

    public function bytes(): string
    {
        return $this->bytes;
    }

    public function metadata(): array
    {
        return [
            "id" => $this->id->value,
            "protocol" => $this->protocol,
            "direction" => $this->direction,
            "message_class" => $this->messageClass,
            "mailbox" => $this->mailbox,
            "external_id" => $this->externalId,
            "sha256" => hash("sha256", $this->bytes),
            "bytes" => strlen($this->bytes),
        ];
    }

    public function __debugInfo(): array
    {
        return ["federal_file" => "[protected]"];
    }

    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }

    public function __serialize(): array
    {
        throw new LogicException(
            trans("Federal files require protected artifact custody."),
        );
    }
}
