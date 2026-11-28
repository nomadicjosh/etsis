<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Aid\Repository\IsirRepository;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlIsirRepository implements IsirRepository
{
    public function __construct(private SqlRecords $sql)
    {
    }
    public function find(EntityId $id): ?array
    {
        return $this->sql->current('sis_isir_applications', $id->value);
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
