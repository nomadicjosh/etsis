<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Admissions\Repository\ApplicationDecisionReviewRepository;
use Domain\Communications\Service\MessageCipher;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;
use PDOException;
use Throwable;

use function Codefy\Framework\Helpers\trans;

final readonly class SqlApplicationDecisionReviewRepository implements ApplicationDecisionReviewRepository
{
    public const string TABLE = 'sis_application_decision_reviews';
    private const int SEALED_LIMIT = 262144;
    private const array COLUMNS = [
        'id', 'application_id', 'person_id', 'decision_id', 'status', 'version', 'opened_at', 'resolved_at',
    ];

    public function __construct(private SqlRecords $sql, private MessageCipher $cipher)
    {
    }

    public function open(EntityId $application): ?array
    {
        $rows = $this->sql->rows(self::TABLE, ['application_id' => $application->value, 'status' => 'open'], 2);
        if (count($rows) > 1) {
            throw new CorruptHistoryException();
        }
        return $rows === [] ? null : $this->read($rows[0]);
    }

    public function find(EntityId $application, EntityId $id): ?array
    {
        $row = $this->sql->rows(self::TABLE, ['application_id' => $application->value, 'id' => $id->value], 1)[0]
        ?? null;
        return $row === null ? null : $this->read($row);
    }

    public function forDecision(EntityId $application, string $decision): array
    {
        $q = $this->sql->quote(...);
        return array_map($this->read(...), $this->sql->fetch(
            'SELECT * FROM ' . $q(self::TABLE) . ' WHERE ' . $q('application_id') . ' = ? AND ' . $q('decision_id')
            . ' = ? ORDER BY ' . $q('id'),
            [$application->value, $decision],
            100,
        ));
    }

    public function save(array $review, ?int $expectedVersion): void
    {
        $row = array_intersect_key($review, array_flip(self::COLUMNS));
        $row['sealed_data'] = $this->cipher->seal(json_encode(
            array_diff_key($review, array_flip(['status', 'version', 'resolved_at'])),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE,
        ));
        if (count($row) !== count(self::COLUMNS) + 1 || strlen($row['sealed_data']) > self::SEALED_LIMIT) {
            throw new CorruptHistoryException();
        }
        if ($expectedVersion === null) {
            try {
                $this->sql->insert(self::TABLE, $row);
            } catch (PDOException $error) {
                if (in_array((string) $error->getCode(), ['23000', '23505'], true)) {
                    throw new ConcurrentModificationException(trans('Refresh the decision review.'));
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
            throw new ConcurrentModificationException(trans('Refresh the decision review.'));
        }
    }

    public function supersede(EntityId $application, string $at): void
    {
        $q = $this->sql->quote(...);
        $this->sql->execute(
            'UPDATE ' . $q(self::TABLE) . ' SET ' . $q('status') . ' = ?, ' . $q('resolved_at') . ' = ?, '
            . $q('version') . ' = ' . $q('version') . ' + 1 WHERE ' . $q('application_id') . ' = ? AND '
            . $q('status') . ' = ?',
            ['superseded', $at, $application->value, 'open'],
        );
    }

    /** @return array<string,mixed> */
    private function read(#[\SensitiveParameter] array $row): array
    {
        try {
            if (!is_string($row['sealed_data'] ?? null) || strlen($row['sealed_data']) > self::SEALED_LIMIT) {
                throw new CorruptHistoryException();
            }
            $sealed = json_decode($this->cipher->open($row['sealed_data']), true, 16, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw new CorruptHistoryException();
        }
        if (!is_array($sealed) || !is_array($sealed['items'] ?? null)) {
            throw new CorruptHistoryException();
        }
        foreach (['id', 'application_id', 'person_id', 'decision_id', 'opened_at'] as $key) {
            if (($sealed[$key] ?? null) !== $row[$key]) {
                throw new CorruptHistoryException();
            }
        }
        return [
            'status' => (string) $row['status'],
            'version' => (int) $row['version'],
            'resolved_at' => $row['resolved_at'] === null ? null : (string) $row['resolved_at'],
        ] + $sealed;
    }
}
