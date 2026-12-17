<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Admissions\AdmissionChangeRequest;
use Domain\Admissions\Repository\AdmissionChangeRequestRepository;
use Domain\Communications\Service\MessageCipher;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;
use PDOException;
use Throwable;

use function Codefy\Framework\Helpers\trans;

final readonly class SqlAdmissionChangeRequestRepository implements AdmissionChangeRequestRepository
{
    public const string TABLE = "sis_admission_change_requests";
    public const string COPIES = "sis_admission_follow_up_recovery_copies";

    public function __construct(
        private SqlRecords $sql,
        private MessageCipher $cipher,
    ) {
    }

    public function find(
        EntityId $application,
        EntityId $id,
    ): ?AdmissionChangeRequest {
        $criteria = ['application_id' => $application->value, 'id' => $id->value];
        $row = $this->sql->rows(self::TABLE, $criteria, 1)[0] ?? null;
        $copy = $this->sql->rows(self::COPIES, $criteria, 1)[0] ?? null;
        $this->assertCopy($row, $copy);
        return $row === null ? null : $this->open($row);
    }

    public function count(EntityId $application): int
    {
        $q = $this->sql->quote(...);
        $queries = [];
        foreach ([self::TABLE, self::COPIES] as $table) {
            $queries[] = 'SELECT ' . $q('id') . ' FROM ' . $q($table) . ' WHERE ' . $q('application_id') . ' = ?';
        }
        return (int) $this->sql->fetch(
            'SELECT COUNT(*) AS ' . $q('n') . ' FROM (' . implode(' UNION ', $queries) . ') ' . $q('requests'),
            [$application->value, $application->value],
            1,
        )[0]['n'];
    }

    public function pending(EntityId $application, string $area): bool
    {
        $criteria = ['application_id' => $application->value, 'area' => $area, 'status' => 'requested'];
        $rows = $this->sql->rows(self::TABLE, $criteria, 2);
        $copies = $this->sql->rows(self::COPIES, $criteria, 2);
        if (count($rows) > 1 || count($copies) > 1) {
            throw new CorruptHistoryException();
        }
        $row = $rows[0] ?? null;
        $this->assertCopy($row, $copies[0] ?? null);
        if ($row === null) {
            return false;
        }
        $record = $this->find($application, new EntityId($row['id']));
        if (($record?->facts()['status'] ?? null) !== 'requested' || $record->facts()['area'] !== $area) {
            throw new ConcurrentModificationException(trans('Refresh this follow-up before responding.'));
        }
        return true;
    }

    private function assertCopy(?array $row, ?array $copy): void
    {
        if ($copy !== null && ($row === null || array_replace($copy, array_intersect_key($row, $copy)) !== $copy)) {
            throw new CorruptHistoryException();
        }
    }

    public function page(
        EntityId $application,
        ?EntityId $owner,
        bool $finished,
        ?EntityId $after,
        bool $repliesOnly = false,
    ): array {
        $q = $this->sql->quote(...);
        $statuses = $repliesOnly ? ['closed'] : ($finished ? ['closed', 'cancelled'] : ['requested']);
        $where = $q('application_id') . ' = ? AND ' . $q('status') .
        (count($statuses) === 1 ? ' = ?' : ' IN (?, ?)');
        $args = [$application->value, ...$statuses];
        if ($owner !== null) {
            $where .= " AND " . $q("owner_user_id") . " = ?";
            $args[] = $owner->value;
        }
        if ($after !== null) {
            $where .= " AND " . $q("id") . " < ?";
            $args[] = $after->value;
        }
        return array_map(
            $this->open(...),
            $this->sql->fetch(
                "SELECT * FROM " .
                    $q(self::TABLE) .
                    " WHERE " .
                    $where .
                    " ORDER BY " .
                    $q("id") .
                    " DESC",
                $args,
                11,
            ),
        );
    }

    private function open(#[\SensitiveParameter] array $row): AdmissionChangeRequest
    {
        $record = $this->retained($row);
        foreach (self::columns($record) as $key => $value) {
            if ((string) $row[$key] !== (string) $value) {
                throw new CorruptHistoryException();
            }
        }
        return $record;
    }

    public function retained(#[\SensitiveParameter] array $row): AdmissionChangeRequest
    {
        try {
            if (!is_string($row['sealed_data']) || strlen($row['sealed_data']) > 32768) {
                throw new CorruptHistoryException();
            }
            return AdmissionChangeRequest::restore(json_decode(
                $this->cipher->open($row['sealed_data']),
                true,
                12,
                JSON_THROW_ON_ERROR,
            ));
        } catch (Throwable) {
            throw new CorruptHistoryException();
        }
    }

    public function copyFailsAuthentication(#[\SensitiveParameter] array $copy): bool
    {
        $sealed = $copy['sealed_data'] ?? null;
        if (!is_string($sealed) || strlen($sealed) > 32768) {
            throw new CorruptHistoryException();
        }
        try {
            $this->cipher->open($sealed);
        } catch (\Defuse\Crypto\Exception\WrongKeyOrModifiedCiphertextException) {
            return true;
        }
        return false;
    }

    public static function columns(AdmissionChangeRequest $request): array
    {
        return array_intersect_key($request->facts(), array_flip([
            'id', 'application_id', 'person_id', 'owner_user_id', 'area', 'status', 'version',
        ]));
    }

    public function save(
        AdmissionChangeRequest $request,
        ?int $expectedVersion,
    ): void {
        $row = self::columns($request) + ['sealed_data' => $this->cipher->seal(
            json_encode($request->facts(), JSON_THROW_ON_ERROR),
        )];
        if (strlen($row['sealed_data']) > 32768) {
            throw new CorruptHistoryException();
        }
        $this->sql->transaction(function () use ($row, $expectedVersion): void {
            $key = ['id' => $row['id']];
            $live = $this->sql->rows(self::TABLE, $key, 1)[0] ?? null;
            $copy = $this->sql->rows(self::COPIES, $key, 1)[0] ?? null;
            $this->assertCopy($live, $copy);
            $this->persist($row, $expectedVersion);
            $fields = array_intersect_key($row, array_flip(['id', 'application_id', 'area', 'status', 'sealed_data']));
            if ($copy === null) {
                $this->sql->insert(self::COPIES, $fields);
            } elseif ($this->sql->update(self::COPIES, $fields, $key) !== 1) {
                throw new ConcurrentModificationException(trans('Refresh this follow-up before responding.'));
            }
        });
    }

    private function persist(#[\SensitiveParameter] array $row, ?int $expectedVersion): void
    {
        if ($expectedVersion === null) {
            try {
                $this->sql->insert(self::TABLE, $row);
            } catch (PDOException $error) {
                if (
                    in_array(
                        (string) $error->getCode(),
                        ["23000", "23505"],
                        true,
                    )
                ) {
                    throw new ConcurrentModificationException(
                        trans("Refresh this follow-up before responding."),
                    );
                }
                throw $error;
            }
        } elseif (
            $this->sql->update(self::TABLE, $row, [
                "id" => $row["id"],
                "application_id" => $row["application_id"],
                "version" => $expectedVersion,
            ]) !== 1
        ) {
            throw new ConcurrentModificationException(
                trans("Refresh this follow-up before responding."),
            );
        }
    }
}
