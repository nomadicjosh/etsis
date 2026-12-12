<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Advising\BookingPolicyRevision;
use Domain\Advising\Repository\BookingPolicyRepository;
use Domain\Communications\Service\MessageCipher;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;
use PDOException;
use Throwable;

use function Codefy\Framework\Helpers\trans;

final readonly class SqlBookingPolicyRepository implements BookingPolicyRepository
{
    public const string LIVE = 'sis_advising_booking_policies';
    public const string COPIES = 'sis_booking_policy_recovery_copies';

    public function __construct(
        private SqlRecords $sql,
        private MessageCipher $cipher,
        private UnitOfWork $transactions,
    ) {
    }

    private function open(#[\SensitiveParameter] array $row): BookingPolicyRevision
    {
        $item = $this->retained($row);
        if ($row['id'] !== $item->facts()['id'] || (string) $row['revision'] !== (string) $item->facts()['revision']) {
            throw new CorruptHistoryException();
        }
        return $item;
    }

    /** Read an authenticated policy before comparing the routing revision. */
    public function retained(#[\SensitiveParameter] array $row): BookingPolicyRevision
    {
        try {
            if (!is_string($row['sealed_data']) || strlen($row['sealed_data']) > 16384) {
                throw new CorruptHistoryException();
            }
            $item = BookingPolicyRevision::restore(json_decode(
                $this->cipher->open($row['sealed_data']),
                true,
                10,
                JSON_THROW_ON_ERROR
            ));
            return $item;
        } catch (Throwable) {
            throw new CorruptHistoryException();
        }
    }

    public function current(): ?BookingPolicyRevision
    {
        return $this->checked();
    }

    public function find(EntityId $id): ?BookingPolicyRevision
    {
        return $this->checked($id);
    }

    private function checked(?EntityId $id = null): ?BookingPolicyRevision
    {
        $q = $this->sql->quote(...);
        $queries = [];
        foreach ([self::LIVE, self::COPIES] as $source => $table) {
            $quoted = $q($table);
            $from = $quoted . ' p';
            $where = $id === null
            ? 'NOT EXISTS (SELECT 1 FROM ' . $quoted . ' n WHERE n.' . $q('revision') . ' > p.' . $q('revision') . ')'
            : 'p.' . $q('id') . ' = ?';
            $queries[] = 'SELECT p.*, ' . $source . ' AS ' . $q('copy_source') . ' FROM ' . $from . ' WHERE ' . $where;
        }
        $rows = array_column($this->sql->fetch(
            implode(' UNION ALL ', $queries),
            $id === null ? [] : [$id->value, $id->value],
            2
        ), null, 'copy_source');
        $live = $rows[0] ?? null;
        $copy = $rows[1] ?? null;
        if (
            $copy !== null && (
            $live === null || $copy['id'] !== $live['id'] || (string) $copy['revision'] !== (string) $live['revision']
            || $copy['sealed_data'] !== $live['sealed_data']
            )
        ) {
            throw new CorruptHistoryException();
        }
        return $live === null ? null : $this->open($live);
    }

    public function page(?int $before = null): array
    {
        $q = $this->sql->quote(...);
        return array_map($this->open(...), $this->sql->fetch(
            'SELECT * FROM ' . $q(self::LIVE)
            . ($before === null ? '' : ' WHERE ' . $q('revision') . ' < ?') . ' ORDER BY ' . $q('revision') . ' DESC',
            $before === null ? [] : [$before],
            11
        ));
    }

    public function save(BookingPolicyRevision $revision): void
    {
        $data = $revision->facts();
        $sealed = $this->cipher->seal(json_encode(
            $data,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        ));
        if (strlen($sealed) > 16384) {
            throw new \LengthException(trans('Use a shorter booking-policy reason.'));
        }
        try {
            $row = ['id' => $data['id'], 'revision' => $data['revision'], 'sealed_data' => $sealed];
            $this->transactions->run(function () use ($row): void {
                $this->sql->insert(self::LIVE, $row);
                $this->sql->insert(self::COPIES, $row);
            });
        } catch (PDOException $error) {
            if (in_array((string) $error->getCode(), ['23000', '23505'], true)) {
                throw new ConcurrentModificationException(trans(
                    'Booking policy changed. Refresh and review the current rules.'
                ));
            }
            throw $error;
        }
    }
}
