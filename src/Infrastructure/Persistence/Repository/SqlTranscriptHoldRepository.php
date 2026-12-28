<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Shared\EventSourcing\HistoryReadLimitException;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transcript\Repository\TranscriptHoldRepository;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlTranscriptHoldRepository implements TranscriptHoldRepository
{
    private const int MAX_ACCOUNTS = 100;

    public function __construct(private SqlRecords $sql)
    {
    }

    public function accounts(EntityId $student, string $currency): array
    {
        $rows = $this->sql->rows(
            'sis_student_accounts',
            ['student_id' => $student->value, 'currency' => $currency],
            self::MAX_ACCOUNTS + 1,
        );
        if (count($rows) > self::MAX_ACCOUNTS) {
            throw new HistoryReadLimitException();
        }
        $ids = array_map(static fn(array $row): string => (string) $row['id'], $rows);
        sort($ids, SORT_STRING);
        return $ids;
    }
}
