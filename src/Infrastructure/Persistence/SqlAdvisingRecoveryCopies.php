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
    private const array KINDS = [
        'sis_advising_appointments' => 'appointment',
        'sis_advising_checkins' => 'checkin',
        'sis_advising_availability' => 'window',
        'sis_advising_availability_series' => 'series',
    ];

    public function __construct(private SqlRecords $sql, private UnitOfWork $transactions)
    {
    }

    public function read(string $table, string $record): ?array
    {
        return $this->sql->rows(self::TABLE, $this->key($table, $record), 1)[0] ?? null;
    }

    /**
     * Resolve a copy and reject two different authenticated states for the same record.
     * @template T
     * @param Closure(array): T $open
     * @return array{T, string}
     */
    public function recover(
        #[\SensitiveParameter] ?array $live,
        #[\SensitiveParameter] ?array $copy,
        Closure $open,
    ): array {
        $source = $copy ?? $live ?? throw new CorruptHistoryException();
        $item = $open($source);
        if ($copy !== null && $live !== null && $live['sealed_data'] !== $copy['sealed_data']) {
            try {
                $open($live);
            } catch (CorruptHistoryException) {
                return [$item, $source['sealed_data']];
            }
            throw new CorruptHistoryException();
        }
        return [$item, $source['sealed_data']];
    }

    /** Keep the already encrypted operational state alongside the live row in the same transaction. */
    public function write(
        string $table,
        #[\SensitiveParameter] array $row,
        ?int $expectedVersion,
        Closure $persist,
    ): void {
        $id = $row['id'];
        $this->transactions->run(function () use ($row, $expectedVersion, $persist, $table, $id): void {
            $before = $expectedVersion === null ? null : $this->sql->current($table, $id);
            $copy = $this->read($table, $id);
            if ($copy !== null && ($before['sealed_data'] ?? null) !== $copy['sealed_data']) {
                throw new CorruptHistoryException();
            }
            $persist();
            if ($copy === null) {
                $this->sql->insert(self::TABLE, ['id' => EntityId::generate()->value, 'sealed_data' => $row['sealed_data']]
                    + $this->key($table, $id));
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

    private function key(string $table, string $record): array
    {
        return ['kind' => self::KINDS[$table] ?? throw new \InvalidArgumentException(), 'record_id' => $record];
    }
}
