<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Admissions\Repository\ApplicationRevisionRepository;
use Domain\Communications\Service\MessageCipher;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlApplicationRevisionCheckpoint;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlApplicationRevisionRepository implements ApplicationRevisionRepository
{
    public const string REQUEST_COPIES = 'sis_answer_request_recovery_copies';
    private SqlApplicationRevisionCheckpoint $checkpoint;

    public function __construct(
        private SqlRecords $sql,
        private MessageCipher $cipher,
    ) {
        $this->checkpoint = new SqlApplicationRevisionCheckpoint($sql, $cipher);
    }

    public function revision(EntityId $application): int
    {
        return $this->checkpoint->revision($application, 'answer_revision');
    }

    public function find(EntityId $id): ?array
    {
        $r = $this->sql->rows('sis_application_revisions', ['id' => $id->value], 1)[0] ?? null;
        $copy = $this->sql->rows(self::REQUEST_COPIES, ['id' => $id->value], 1)[0] ?? null;
        $this->assertRequestCopy($r, $copy);
        return $r === null ? null : $this->open($r);
    }

    public function pending(EntityId $application): ?array
    {
        $key = ['application_id' => $application->value, 'status' => 'requested'];
        $rows = $this->sql->rows('sis_application_revisions', $key, 2);
        $copies = $this->sql->rows(self::REQUEST_COPIES, $key, 2);
        if (count($rows) > 1 || count($copies) > 1) {
            throw new CorruptHistoryException();
        }
        $r = $rows[0] ?? null;
        $this->assertRequestCopy($r, $copies[0] ?? null);
        if ($r === null) {
            return null;
        }
        $record = $this->find(new EntityId($r['id']));
        if (($record['status'] ?? null) !== 'requested' || $record['application_id'] !== $application->value) {
            throw new ConcurrentModificationException('The correction request changed. Reload it.');
        }
        return $record;
    }

    private function assertRequestCopy(?array $row, ?array $copy): void
    {
        if ($copy !== null && ($row === null || array_replace($copy, array_intersect_key($row, $copy)) !== $copy)) {
            throw new CorruptHistoryException();
        }
    }

    private function open(#[\SensitiveParameter] array $row): array
    {
        $record = $this->decode($row);
        foreach (['id', 'application_id', 'owner_user_id', 'status', 'version'] as $key) {
            if ((string) $row[$key] !== (string) $record[$key]) {
                throw new CorruptHistoryException();
            }
        }
        return $record;
    }

    /** Internal recovery reader. The caller must verify the authenticated artifact against its journal reference. */
    public function retainedSubmission(#[\SensitiveParameter] array $row): array
    {
        $record = $this->decode($row);
        if (
            $record['id'] !== $row['id'] || $record['status'] !== 'submitted' ||
            $record['owner_user_id'] !== ($record['artifact']['owner_user_id'] ?? null)
        ) {
            throw new CorruptHistoryException();
        }
        return $record;
    }

    /** Authenticate working state and verify the immutable request and cancellation receipts. */
    public function retainedRequest(#[\SensitiveParameter] array $row): array
    {
        $record = $this->decode($row);
        if (
            $record['id'] !== $row['id'] ||
            !in_array($record['status'], ['requested', 'cancelled'], true) ||
            $record['artifact'] !== null ||
            $record['version'] !== ($record['status'] === 'requested' ? 0 : 1)
        ) {
            throw new CorruptHistoryException();
        }
        $receipt = $record['request_receipt'];
        $this->assertReceipt($receipt, $record, 'request', 'requested');
        if ($receipt['actor'] !== $record['requested_by'] || !is_string($record['requested_at'])) {
            throw new CorruptHistoryException();
        }
        if ($record['status'] === 'cancelled') {
            $cancellation = $record['cancellation'];
            if (
                !is_array($cancellation) || !is_string($cancellation['reason'] ?? null) ||
                !is_string($cancellation['at'] ?? null)
            ) {
                throw new CorruptHistoryException();
            }
            $this->assertReceipt($cancellation, $record, 'cancel', 'cancelled');
        } elseif ($record['cancellation'] !== null) {
            throw new CorruptHistoryException();
        }
        return $record;
    }

    private function assertReceipt(array $receipt, array $record, string $action, string $status): void
    {
        $result = $receipt['result'] ?? [];
        if (
            !is_string($receipt['operation'] ?? null) || !is_string($receipt['actor'] ?? null) ||
            !is_array($result) || count($result) !== 4 ||
            ($result['application_id'] ?? null) !== $record['application_id'] ||
            ($result['revision_id'] ?? null) !== $record['id'] ||
            ($result['action'] ?? null) !== $action || ($result['status'] ?? null) !== $status
        ) {
            throw new CorruptHistoryException();
        }
        new EntityId($receipt['operation']);
        new EntityId($receipt['actor']);
    }

    public function readable(#[\SensitiveParameter] array $row): bool
    {
        try {
            $this->decode($row);
            return true;
        } catch (CorruptHistoryException) {
            return false;
        }
    }

    public function copyFailsAuthentication(#[\SensitiveParameter] array $copy): bool
    {
        $sealed = $copy['sealed_data'] ?? null;
        if (!is_string($sealed) || strlen($sealed) > 1000000) {
            throw new CorruptHistoryException();
        }
        try {
            $this->cipher->open($sealed);
        } catch (\Defuse\Crypto\Exception\WrongKeyOrModifiedCiphertextException) {
            return true;
        }
        return false;
    }

    private function decode(#[\SensitiveParameter] array $row): array
    {
        try {
            if (
                !is_string($row["sealed_data"]) ||
                strlen($row["sealed_data"]) > 1000000
            ) {
                throw new CorruptHistoryException();
            }
            $p = json_decode(
                $this->cipher->open($row["sealed_data"]),
                true,
                32,
                JSON_THROW_ON_ERROR,
            );
            if (
                !is_array($p) ||
                count($p) !== 11 ||
                !in_array(
                    $p["status"] ?? null,
                    ["requested", "cancelled", "submitted"],
                    true,
                ) ||
                !is_int($p["version"]) ||
                $p["version"] < 0 ||
                !is_string($p["instructions"]) ||
                !is_array($p["request_receipt"]) ||
                ($p["artifact"] !== null && !is_array($p["artifact"]))
            ) {
                throw new CorruptHistoryException();
            }
            return $p;
        } catch (\Throwable) {
            throw new CorruptHistoryException();
        }
    }
    public function save(
        #[\SensitiveParameter] array $record,
        int $expected,
        bool $new,
    ): void {
        $this->sql->transaction(function () use ($record, $expected, $new): void {
            $this->persist($record, $expected, $new);
        });
    }

    private function persist(#[\SensitiveParameter] array $record, int $expected, bool $new): void
    {
        $app = new EntityId($record["application_id"]);
        if ($this->revision($app) !== $expected) {
            throw new ConcurrentModificationException(
                "Application answers changed. Reload them.",
            );
        }
        $old = $this->find(new EntityId($record["id"]));
        if (
            ($new && $old !== null) ||
            (!$new && ($old === null || $old["status"] !== "requested"))
        ) {
            throw new ConcurrentModificationException(
                "The answer artifact is already closed. Reload it.",
            );
        }
        $row = array_intersect_key(
            $record,
            array_flip([
                "id",
                "application_id",
                "owner_user_id",
                "status",
                "version",
            ]),
        );
        $row["sealed_data"] = $this->cipher->seal(
            json_encode($record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        );
        $this->open($row);
        if ($new) {
            $this->sql->insert("sis_application_revisions", $row);
        } elseif (
            $this->sql->update("sis_application_revisions", $row, [
                "id" => $record["id"],
                "version" => $old["version"],
                "status" => "requested",
            ]) !== 1
        ) {
            throw new ConcurrentModificationException(
                "The correction request changed. Reload it.",
            );
        }
        $key = ['id' => $row['id']];
        $copy = $this->sql->rows(self::REQUEST_COPIES, $key, 1)[0] ?? null;
        if ($record['status'] === 'submitted') {
            $this->sql->insert('sis_application_revision_copies', [
                'id' => $row['id'], 'sealed_data' => $row['sealed_data'],
            ]);
            if ($copy !== null) {
                $this->sql->execute(
                    'DELETE FROM ' . $this->sql->quote(self::REQUEST_COPIES) . ' WHERE ' . $this->sql->quote('id') . ' = ?',
                    [$row['id']],
                );
            }
        } else {
            $this->retainedRequest($row);
            $fields = array_intersect_key($row, array_flip(['id', 'application_id', 'status', 'sealed_data']));
            if ($copy === null) {
                $this->sql->insert(self::REQUEST_COPIES, $fields);
            } elseif ($this->sql->update(self::REQUEST_COPIES, $fields, $key) !== 1) {
                throw new ConcurrentModificationException('The correction request changed. Reload it.');
            }
        }
        $this->checkpoint->advance($app, 'answer_revision', $expected);
    }
}
