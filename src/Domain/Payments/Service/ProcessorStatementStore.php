<?php

declare(strict_types=1);

namespace Domain\Payments\Service;

use Domain\Communications\Service\MessageCipher;
use Domain\Payments\Repository\ProcessorStatementRepository;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** Disposable working inventory, never an authoritative financial publication. */
final readonly class ProcessorStatementStore
{
    public const string TARGET = "processor_statements";

    public function __construct(
        public ProcessorStatementRepository $records,
        private MessageCipher $cipher,
    ) {
    }

    public function load(EntityId $id, EntityId $owner): array
    {
        $row = $this->records->find($id);
        if ($row === null || $row["owner_user_id"] !== $owner->value) {
            throw new AccessDeniedException();
        }
        try {
            if (
                strlen($row["encrypted_payload"]) > 3 * 1024 * 1024 ||
                !hash_equals(
                    $row["payload_hash"],
                    hash("sha256", $row["encrypted_payload"]),
                )
            ) {
                throw new CorruptHistoryException();
            }
            $p = json_decode(
                $this->cipher->open($row["encrypted_payload"]),
                true,
                16,
                JSON_THROW_ON_ERROR,
            );
            if (
                $p["id"] !== $id->value ||
                $p["owner"] !== $owner->value ||
                $p["version"] !== (int) $row["version"] ||
                !is_array($p["rows"]) ||
                !array_is_list($p["rows"]) ||
                count($p["rows"]) > 5000
            ) {
                throw new CorruptHistoryException();
            }
            return $p;
        } catch (\Throwable) {
            throw new CorruptHistoryException();
        }
    }

    public function save(array $p, int $expected): array
    {
        $p["version"] = $expected + 1;
        $sealed = $this->cipher->seal(json_encode($p, JSON_THROW_ON_ERROR));
        if (strlen($sealed) > 3 * 1024 * 1024) {
            throw new ConcurrentModificationException(
                trans("The statement exceeds the private inventory limit."),
            );
        }
        $this->records->save(
            new EntityId($p["id"]),
            [
                "owner_user_id" => $p["owner"],
                "version" => $p["version"],
                "payload_hash" => hash("sha256", $sealed),
                "encrypted_payload" => $sealed,
            ],
            $expected,
        );
        return $p;
    }
}
