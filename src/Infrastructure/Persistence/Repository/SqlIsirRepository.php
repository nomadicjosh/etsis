<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Aid\Repository\IsirRepository;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Domain\Shared\ValueObject\DerivedIdentity;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlIsirRepository implements IsirRepository
{
    public function __construct(private SqlRecords $sql)
    {
    }
    public function find(EntityId $id, bool $lock = true): ?array
    {
        return $lock ? $this->sql->current('sis_isir_applications', $id->value) :
        ($this->sql->rows('sis_isir_applications', ['id' => $id->value], 1)[0] ?? null);
    }
    public function page(?EntityId $after = null): array
    {
        $q = $this->sql->quote(...);
        return $this->sql->fetch(
            'SELECT * FROM ' . $q('sis_isir_applications') .
            ($after === null ? '' : ' WHERE ' . $q('id') . ' > ?') . ' ORDER BY ' . $q('id'),
            $after === null ? [] : [$after->value],
            21
        );
    }
    public function people(EntityId $application): array
    {
        $rows = $this->sql->rows('sis_isir_person_links', ['application_id' => $application->value], 301);
        $ids = array_column($rows, 'person_id');
        sort($ids, SORT_STRING);
        return $ids;
    }

    public function indexPeople(EntityId $application, array $people): void
    {
        $q = $this->sql->quote(...);
        $this->sql->execute(
            'DELETE FROM ' . $q('sis_isir_person_links') . ' WHERE ' . $q('application_id') . ' = ?',
            [$application->value]
        );
        foreach ($people as $person) {
            $this->sql->insert('sis_isir_person_links', [
                'id' => DerivedIdentity::from($application, 'sis.isir_person:' . $person)->value,
                'application_id' => $application->value, 'person_id' => $person,
            ]);
        }
        $this->sql->update('sis_isir_applications', ['people_indexed' => 1], ['id' => $application->value]);
    }

    public function forPerson(EntityId $person): array
    {
        if ($this->sql->rows('sis_isir_applications', ['people_indexed' => 0], 1) !== []) {
            throw new \Domain\Shared\EventSourcing\CorruptHistoryException(
                'Rebuild the retained ISIR person index before coordinated review.',
            );
        }
        $q = $this->sql->quote(...);
        return $this->sql->fetch('SELECT ' . $q('application_id') . ' FROM ' . $q('sis_isir_person_links') .
            ' WHERE ' . $q('person_id') . ' = ? ORDER BY ' . $q('application_id'), [$person->value], 41);
    }

    public function save(EntityId $id, array $data, int $expected): void
    {
        if ($expected === 0) {
            $this->sql->insert('sis_isir_applications', ['id' => $id->value] + $data);
        } elseif (
            $this->sql->update(
                'sis_isir_applications',
                $data,
                ['id' => $id->value, 'version' => $expected]
            ) !== 1
        ) {
            throw new ConcurrentModificationException();
        }
    }
}
