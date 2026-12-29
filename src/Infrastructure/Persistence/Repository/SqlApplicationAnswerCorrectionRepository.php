<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Admissions\ApplicationAnswerCorrection;
use Domain\Admissions\Repository\ApplicationAnswerCorrectionRepository;
use Domain\Communications\Service\MessageCipher;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;
use PDOException;
use Throwable;

use function Codefy\Framework\Helpers\trans;

final readonly class SqlApplicationAnswerCorrectionRepository implements ApplicationAnswerCorrectionRepository
{
    public const string TABLE = 'sis_application_answer_corrections';
    private const int SEALED_LIMIT = 65536;

    public function __construct(private SqlRecords $sql, private MessageCipher $cipher)
    {
    }

    public function find(EntityId $application, EntityId $id): ?ApplicationAnswerCorrection
    {
        $row = $this->sql->rows(self::TABLE, ['application_id' => $application->value, 'id' => $id->value], 1)[0]
        ?? null;
        return $row === null ? null : $this->open($row);
    }

    public function count(EntityId $application): int
    {
        $q = $this->sql->quote(...);
        return (int) $this->sql->fetch(
            'SELECT COUNT(*) AS ' . $q('n') . ' FROM ' . $q(self::TABLE) . ' WHERE ' . $q('application_id') . ' = ?',
            [$application->value],
            1,
        )[0]['n'];
    }

    public function openFields(EntityId $application): array
    {
        $fields = [];
        $criteria = ['application_id' => $application->value, 'status' => 'requested'];
        foreach ($this->sql->rows(self::TABLE, $criteria) as $row) {
            $record = $this->open($row);
            if (isset($fields[$record->facts()['field']])) {
                throw new CorruptHistoryException();
            }
            $fields[$record->facts()['field']] = true;
        }
        return array_keys($fields);
    }

    public function page(EntityId $application, ?EntityId $owner, bool $finished, ?EntityId $after): array
    {
        $q = $this->sql->quote(...);
        $where = $q('application_id') . ' = ? AND ' . $q('status')
        . ($finished ? ' IN (?, ?, ?)' : ' = ?');
        $args = [$application->value, ...($finished ? ['approved', 'declined', 'cancelled'] : ['requested'])];
        if ($owner !== null) {
            $where .= ' AND ' . $q('owner_user_id') . ' = ?';
            $args[] = $owner->value;
        }
        if ($after !== null) {
            $where .= ' AND ' . $q('id') . ' < ?';
            $args[] = $after->value;
        }
        return array_map($this->open(...), $this->sql->fetch(
            'SELECT * FROM ' . $q(self::TABLE) . ' WHERE ' . $where . ' ORDER BY ' . $q('id') . ' DESC',
            $args,
            11,
        ));
    }

    public function save(ApplicationAnswerCorrection $correction, ?int $expectedVersion): void
    {
        $facts = $correction->facts();
        $row = self::columns($facts) + ['sealed_data' => $this->cipher->seal(
            json_encode($facts, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        )];
        if (strlen($row['sealed_data']) > self::SEALED_LIMIT) {
            throw new CorruptHistoryException();
        }
        if ($expectedVersion === null) {
            try {
                $this->sql->insert(self::TABLE, $row);
            } catch (PDOException $error) {
                if (in_array((string) $error->getCode(), ['23000', '23505'], true)) {
                    throw new ConcurrentModificationException(trans('Refresh the answer correction requests.'));
                }
                throw $error;
            }
            return;
        }
        $changed = $this->sql->update(self::TABLE, $row, [
            'id' => $row['id'],
            'application_id' => $row['application_id'],
            'version' => $expectedVersion,
        ]);
        if ($changed !== 1) {
            throw new ConcurrentModificationException(trans('Refresh the answer correction requests.'));
        }
    }

    /** @return array<string,mixed> */
    private static function columns(#[\SensitiveParameter] array $facts): array
    {
        return [
            'id' => $facts['id'],
            'application_id' => $facts['application_id'],
            'person_id' => $facts['person_id'],
            'owner_user_id' => $facts['owner_user_id'],
            'field_key' => $facts['field'],
            'status' => $facts['status'],
            'version' => $facts['version'],
            'created_at' => $facts['created_at'],
            'resolved_at' => $facts['resolved_at'],
        ];
    }

    private function open(#[\SensitiveParameter] array $row): ApplicationAnswerCorrection
    {
        try {
            if (!is_string($row['sealed_data'] ?? null) || strlen($row['sealed_data']) > self::SEALED_LIMIT) {
                throw new CorruptHistoryException();
            }
            $record = ApplicationAnswerCorrection::restore(json_decode(
                $this->cipher->open($row['sealed_data']),
                true,
                8,
                JSON_THROW_ON_ERROR,
            ));
        } catch (Throwable) {
            throw new CorruptHistoryException();
        }
        foreach (self::columns($record->facts()) as $key => $value) {
            if ((string) ($row[$key] ?? '') !== (string) ($value ?? '')) {
                throw new CorruptHistoryException();
            }
        }
        return $record;
    }
}
