<?php

declare(strict_types=1);

namespace Infrastructure\Persistence;

use Domain\Communications\Service\MessageCipher;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Throwable;

final readonly class SqlApplicationRevisionCheckpoint
{
    public const string TABLE = 'sis_application_revision_checkpoints';
    private const array COUNTERS = ['answer_revision', 'withdrawal_revision'];

    public function __construct(private SqlRecords $sql, private MessageCipher $cipher)
    {
    }

    public function initialize(EntityId $application, EntityId $person): void
    {
        $this->sql->insert(self::TABLE, [
            'id' => $application->value,
            'sealed_data' => $this->seal([
                'id' => $application->value, 'person_id' => $person->value,
                'answer_revision' => 0, 'withdrawal_revision' => 0,
            ]),
        ]);
    }

    public function revision(EntityId $application, string $counter): int
    {
        $row = $this->sql->one('sis_applications', ['id' => $application->value]);
        $facts = $this->facts($row);
        $copy = $this->sql->rows(self::TABLE, ['id' => $application->value], 1)[0] ?? null;
        if ($copy !== null && $this->open($copy) !== $facts) {
            throw new CorruptHistoryException();
        }
        return $facts[$counter];
    }

    /** The parent row and checkpoint advance together with the accepted request. */
    public function advance(EntityId $application, string $counter, int $expected): void
    {
        $key = ['id' => $application->value];
        $row = $this->sql->current('sis_applications', $application->value)
        ?? throw new ConcurrentModificationException();
        $facts = $this->facts($row);
        $copy = $this->sql->rows(self::TABLE, $key, 1)[0] ?? null;
        if ($copy !== null && $this->open($copy) !== $facts) {
            throw new CorruptHistoryException();
        }
        if ($facts[$counter] !== $expected || $expected >= 1999999999) {
            throw new ConcurrentModificationException();
        }
        $facts[$counter] = $expected + 1;
        if ($this->sql->update('sis_applications', [$counter => $facts[$counter]], $key + [$counter => $expected]) !== 1) {
            throw new ConcurrentModificationException();
        }
        $sealed = ['sealed_data' => $this->seal($facts)];
        if ($copy === null) {
            $this->sql->insert(self::TABLE, $key + $sealed);
        } elseif ($this->sql->update(self::TABLE, $sealed, $key) !== 1) {
            throw new ConcurrentModificationException();
        }
    }

    public function open(#[\SensitiveParameter] array $copy): array
    {
        try {
            $sealed = $copy['sealed_data'];
            if (!is_string($sealed) || strlen($sealed) > 4096) {
                throw new CorruptHistoryException();
            }
            $data = json_decode($this->cipher->open($sealed), true, 4, JSON_THROW_ON_ERROR);
            if (
                !is_array($data) || count($data) !== 5 || ($data['purpose'] ?? null) !== 'admissions.revisions' ||
                ($data['id'] ?? null) !== $copy['id'] ||
                !is_int($data['answer_revision'] ?? null) || !is_int($data['withdrawal_revision'] ?? null)
            ) {
                throw new CorruptHistoryException();
            }
            new EntityId($data['id']);
            new EntityId($data['person_id']);
            return $this->facts($data);
        } catch (Throwable) {
            throw new CorruptHistoryException();
        }
    }

    private function facts(array $row): array
    {
        $facts = ['id' => $row['id'], 'person_id' => $row['person_id']];
        foreach (self::COUNTERS as $field) {
            $value = filter_var($row[$field], FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 0, 'max_range' => 1999999999],
            ]);
            if ($value === false) {
                throw new CorruptHistoryException();
            }
            $facts[$field] = $value;
        }
        return $facts;
    }

    private function seal(array $facts): string
    {
        return $this->cipher->seal(json_encode(['purpose' => 'admissions.revisions'] + $facts, JSON_THROW_ON_ERROR));
    }
}
