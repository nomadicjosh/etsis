<?php

declare(strict_types=1);

namespace Infrastructure\EventSourcing;

use Domain\Shared\EventSourcing\HistoricalIntegrityVerifier;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;
use InvalidArgumentException;
use Throwable;

/**
 * Trusted-operator incident containment of protected streams. Containing a stream makes the event store refuse new
 * appends to it; reads, accepted retries and every other stream keep working. Nothing in history is changed or
 * deleted; the containment log records who contained or released a stream, why and when.
 */
final readonly class SqlStreamContainment
{
    public const int DOMAIN_LIMIT = 500;

    public function __construct(
        private SqlRecords $sql,
        private UnitOfWork $transactions,
        private Clock $clock,
        private HistoricalIntegrityVerifier $verifier,
    ) {
    }

    /** @return array{status:string,stream_type:string} */
    public function contain(EntityId $stream, string $reason, string $operator): array
    {
        $reason = self::reason($reason);
        return $this->transactions->run(function () use ($stream, $reason, $operator): array {
            $head = $this->sql->rows('sis_history_streams', ['id' => $stream->value], 1)[0] ?? null;
            if ($head === null) {
                return ['status' => 'not_found', 'stream_type' => ''];
            }
            if ($this->sql->rows('sis_history_containments', ['stream_id' => $stream->value], 1) !== []) {
                return ['status' => 'already_contained', 'stream_type' => (string) $head['stream_type']];
            }
            $log = $this->log($stream, 'contained', $reason, $operator);
            $this->sql->insert('sis_history_containments', [
                'stream_id' => $stream->value,
                'stream_type' => (string) $head['stream_type'],
                'log_id' => $log,
                'contained_at' => $this->clock->now()->getTimestamp(),
            ]);
            return ['status' => 'contained', 'stream_type' => (string) $head['stream_type']];
        });
    }

    /**
     * Contain every stream of one stream type, when triage shows a domain-level failure. Bounded; a larger domain
     * needs maintenance mode instead.
     * @return array{status:string,contained:int,already:int}
     */
    public function containType(string $type, string $reason, string $operator): array
    {
        if (preg_match('/^[a-z][a-z0-9_]{0,190}$/D', $type) !== 1) {
            throw new InvalidArgumentException('Use a recorded stream type.');
        }
        $reason = self::reason($reason);
        $q = $this->sql->quote(...);
        $heads = $this->sql->fetch(
            'SELECT ' . $q('id') . ' FROM ' . $q('sis_history_streams') . ' WHERE ' . $q('stream_type') . ' = ? ORDER BY '
                . $q('id'),
            [$type],
            self::DOMAIN_LIMIT + 1,
        );
        if ($heads === []) {
            return ['status' => 'not_found', 'contained' => 0, 'already' => 0];
        }
        if (count($heads) > self::DOMAIN_LIMIT) {
            return ['status' => 'too_many_use_maintenance', 'contained' => 0, 'already' => 0];
        }
        return $this->transactions->run(function () use ($heads, $reason, $operator): array {
            $contained = $already = 0;
            foreach ($heads as $head) {
                $result = $this->contain(new EntityId((string) $head['id']), $reason, $operator);
                $result['status'] === 'contained' ? $contained++ : $already++;
            }
            return ['status' => 'contained', 'contained' => $contained, 'already' => $already];
        });
    }

    /**
     * Release requires the stream to verify again. After an approved isolated restore the operator may release
     * a stream whose check is still limited or changed with an explicit reason; a failed check is never released.
     * @return array{status:string,check:string}
     */
    public function release(EntityId $stream, string $reason, string $operator, bool $afterRestore = false): array
    {
        $reason = self::reason($reason);
        if ($this->sql->rows('sis_history_containments', ['stream_id' => $stream->value], 1) === []) {
            return ['status' => 'not_contained', 'check' => 'not_run'];
        }
        try {
            $check = (string) $this->verifier->verifyStream($stream, 2000)['status'];
        } catch (Throwable) {
            $check = 'failed';
        }
        if ($check !== 'verified' && !($afterRestore && in_array($check, ['limited', 'changed'], true))) {
            return ['status' => 'still_failing', 'check' => $check];
        }
        return $this->transactions->run(function () use ($stream, $reason, $operator, $afterRestore, $check): array {
            $q = $this->sql->quote(...);
            $removed = $this->sql->execute(
                'DELETE FROM ' . $q('sis_history_containments') . ' WHERE ' . $q('stream_id') . ' = ?',
                [$stream->value],
            );
            if ($removed !== 1) {
                return ['status' => 'not_contained', 'check' => $check];
            }
            $this->log($stream, $afterRestore ? 'released_restore' : 'released', $reason, $operator);
            return ['status' => 'released', 'check' => $check];
        });
    }

    /** @return list<array{stream_reference:string,stream_type:string,contained_at:int}> */
    public function list(int $limit = 50): array
    {
        if ($limit < 1 || $limit > 500) {
            throw new InvalidArgumentException('Use a list limit from 1 to 500.');
        }
        $q = $this->sql->quote(...);
        return array_map(static fn(array $row): array => [
            'stream_reference' => (string) $row['stream_id'],
            'stream_type' => (string) $row['stream_type'],
            'contained_at' => (int) $row['contained_at'],
        ], $this->sql->fetch(
            'SELECT * FROM ' . $q('sis_history_containments') . ' ORDER BY ' . $q('contained_at') . ', '
                . $q('stream_id'),
            [],
            $limit,
        ));
    }

    public function count(): int
    {
        $q = $this->sql->quote(...);
        return (int) ($this->sql->fetch('SELECT COUNT(*) AS ' . $q('n') . ' FROM ' . $q('sis_history_containments'))
            [0]['n'] ?? 0);
    }

    private function log(EntityId $stream, string $action, string $reason, string $operator): string
    {
        $id = EntityId::generate()->value;
        $this->sql->insert('sis_history_containment_log', [
            'id' => $id,
            'stream_id' => $stream->value,
            'action' => $action,
            'reason' => $reason,
            'operator' => self::operator($operator),
            'recorded_at' => $this->clock->now()->getTimestamp(),
        ]);
        return $id;
    }

    private static function reason(string $reason): string
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500 || preg_match('/[\x00-\x1F\x7F]/u', $reason) === 1) {
            throw new InvalidArgumentException('Give a reason of 5 to 500 characters.');
        }
        return $reason;
    }

    private static function operator(string $operator): string
    {
        $operator = preg_replace('/[^A-Za-z0-9._@-]/', '', $operator) ?? '';
        return $operator === '' ? 'operator' : substr($operator, 0, 80);
    }

    public function __debugInfo(): array
    {
        return ['stream_containment' => '[operator incident containment]'];
    }
}
