<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Communications\Service\MessageCipher;
use Domain\Finance\Repository\TaxFormRequestRepository;
use Domain\Finance\TaxFormRequest;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;
use Throwable;

final readonly class SqlTaxFormRequestRepository implements TaxFormRequestRepository
{
    private const string TABLE = 'sis_tax_form_requests';

    public function __construct(private SqlRecords $sql, private MessageCipher $cipher)
    {
    }

    public function find(EntityId $id): ?TaxFormRequest
    {
        $row = $this->sql->rows(self::TABLE, ['id' => $id->value], 1)[0] ?? null;
        return $row === null ? null : $this->open($row);
    }

    public function page(EntityId $actor, ?EntityId $student, ?EntityId $after = null): array
    {
        $q = $this->sql->quote(...);
        $query = 'SELECT r.* FROM ' . $q(self::TABLE) . ' r';
        if ($student === null) {
            $query .= ' JOIN ' . $q('sis_students') . ' s ON s.' . $q('id') . ' = r.' . $q('student_id')
            . ' JOIN ' . $q('sis_persons') . ' p ON p.' . $q('id') . ' = s.' . $q('person_id')
            . ' WHERE p.' . $q('owner_user_id') . ' = r.' . $q('owner_user_id')
            . ' AND r.' . $q('state') . ' = ? AND r.' . $q('owner_user_id') . ' <> ?';
            $params = ['open', $actor->value];
        } else {
            $query .= ' WHERE r.' . $q('student_id') . ' = ? AND r.' . $q('owner_user_id') . ' = ?';
            $params = [$student->value, $actor->value];
        }
        if ($after !== null) {
            $query .= ' AND r.' . $q('id') . ($student === null ? ' > ?' : ' < ?');
            $params[] = $after->value;
        }
        $query .= ' ORDER BY r.' . $q('id') . ($student === null ? ' ASC' : ' DESC');
        return array_map($this->open(...), $this->sql->fetch($query, $params, 11));
    }

    public function pending(EntityId $student, EntityId $owner): array
    {
        return array_map($this->open(...), $this->sql->rows(self::TABLE, [
            'student_id' => $student->value, 'owner_user_id' => $owner->value, 'state' => 'open',
        ], 101));
    }

    public function add(TaxFormRequest $request): void
    {
        $this->sql->insert(self::TABLE, [
            'id' => $request->id->value,
            'student_id' => $request->student->value,
            'owner_user_id' => $request->owner->value,
            'state' => 'open',
            'sealed_data' => $this->cipher->seal(json_encode($request->facts(), JSON_THROW_ON_ERROR)),
        ]);
    }

    public function finish(TaxFormRequest $request): void
    {
        $changed = $this->sql->update(self::TABLE, [
            'state' => 'closed',
            'sealed_data' => $this->cipher->seal(json_encode($request->facts(), JSON_THROW_ON_ERROR)),
        ], [
            'id' => $request->id->value,
            'student_id' => $request->student->value,
            'owner_user_id' => $request->owner->value,
            'state' => 'open',
        ]);
        if ($changed !== 1) {
            throw new ConcurrentModificationException('Reopen this tax form request.');
        }
    }

    private function open(#[\SensitiveParameter] array $row): TaxFormRequest
    {
        try {
            $facts = json_decode($this->cipher->open($row['sealed_data']), true, 4, JSON_THROW_ON_ERROR);
            $request = TaxFormRequest::restore($facts);
        } catch (Throwable) {
            throw new CorruptHistoryException();
        }
        if (
            $row['id'] !== $request->id->value || $row['student_id'] !== $request->student->value ||
            $row['owner_user_id'] !== $request->owner->value ||
            $row['state'] !== ($request->status === 'open' ? 'open' : 'closed')
        ) {
            throw new CorruptHistoryException();
        }
        return $request;
    }
}
