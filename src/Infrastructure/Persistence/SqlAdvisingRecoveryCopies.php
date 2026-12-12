<?php

declare(strict_types=1);

namespace Infrastructure\Persistence;

use Closure;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;

final readonly class SqlAdvisingRecoveryCopies
{
    private const string TABLE = 'sis_advising_recovery_copies';

    public function __construct(private SqlRecords $sql, private UnitOfWork $transactions)
    {
    }

    public function read(bool $appointment, string $record): ?array
    {
        return $this->sql->rows(self::TABLE, $this->key($appointment, $record), 1)[0] ?? null;
    }

    /** Keep the already encrypted operational state alongside the live row in the same transaction. */
    public function write(
        bool $appointment,
        #[\SensitiveParameter] array $row,
        ?int $expectedVersion,
        Closure $persist,
    ): void {
        $table = $appointment ? 'sis_advising_appointments' : 'sis_advising_checkins';
        $id = $row['id'];
        $this->transactions->run(function () use ($appointment, $row, $expectedVersion, $persist, $table, $id): void {
            $before = $expectedVersion === null ? null : $this->sql->current($table, $id);
            $copy = $this->read($appointment, $id);
            if ($copy !== null && ($before['sealed_data'] ?? null) !== $copy['sealed_data']) {
                throw new CorruptHistoryException();
            }
            $persist();
            if ($copy === null) {
                $this->sql->insert(self::TABLE, ['id' => EntityId::generate()->value, 'sealed_data' => $row['sealed_data']]
                    + $this->key($appointment, $id));
            } elseif (
                $this->sql->update(
                    self::TABLE,
                    ['sealed_data' => $row['sealed_data']],
                    ['id' => $copy['id'], 'sealed_data' => $copy['sealed_data']],
                ) !== 1
            ) {
                throw new ConcurrentModificationException();
            }
        });
    }

    private function key(bool $appointment, string $record): array
    {
        return ['kind' => $appointment ? 'appointment' : 'checkin', 'record_id' => $record];
    }
}
