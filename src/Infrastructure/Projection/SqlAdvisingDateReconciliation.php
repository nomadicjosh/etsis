<?php

declare(strict_types=1);

namespace Infrastructure\Projection;

use Domain\Communications\Service\MessageCipher;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\AdvisingCheckInStorage;
use Infrastructure\Persistence\SqlRecords;

/** Repairs date columns from one authenticated operational check-in, not from the event journal. */
final readonly class SqlAdvisingDateReconciliation
{
    public function __construct(
        private SqlRecords $sql,
        private MessageCipher $cipher,
        private UnitOfWork $transactions,
    ) {
    }

    public function run(EntityId $id, bool $apply): string
    {
        return $this->transactions->run(function () use ($id, $apply): string {
            $criteria = ['id' => $id->value];
            $table = 'sis_advising_checkins';
            $row = $apply
                ? $this->sql->current($table, $id->value)
                : ($this->sql->rows($table, $criteria, 1)[0] ?? null);
            if ($row === null) {
                return 'not_found';
            }

            $dates = AdvisingCheckInStorage::dates(AdvisingCheckInStorage::open($row, $this->cipher));
            if (array_diff_key($dates, $row) !== []) {
                throw new CorruptHistoryException();
            }
            $matches = array_replace($row, $dates) === $row;
            $expected = $row;
            if ($apply && !$matches) {
                if ($this->sql->update($table, $dates, $criteria + ['version' => $row['version']]) !== 1) {
                    throw new ConcurrentModificationException('The selected check-in changed.');
                }
                $expected = array_replace($row, $dates);
            }
            if (($this->sql->rows($table, $criteria, 1)[0] ?? null) !== $expected) {
                throw new ConcurrentModificationException('The selected check-in changed.');
            }

            return $matches ? 'ready' : ($apply ? 'applied' : 'needs_reconciliation');
        });
    }
}
