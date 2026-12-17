<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Admissions\Repository\AdmissionDocumentRepository;
use Domain\Admissions\Service\AdmissionDocumentPolicy;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlAdmissionDocumentRepository implements AdmissionDocumentRepository
{
    public function __construct(private SqlRecords $sql)
    {
    }
    public function find(EntityId $id): ?array
    {
        return $this->sql->rows('sis_admission_documents', ['id' => $id->value], 1)[0] ?? null;
    }
    public function forApplication(EntityId $application): array
    {
        $q = $this->sql->quote(...);
        return $this->sql->fetch(
            'SELECT * FROM ' . $q('sis_admission_documents') . ' WHERE '
            . $q('application_id') . ' = ? AND ' . $q('status') . ' <> ? ORDER BY ' . $q('id'),
            [$application->value, 'purged'],
            AdmissionDocumentPolicy::MAX_PER_APPLICATION + 1
        );
    }
    public function retainedCount(EntityId $person): int
    {
        $q = $this->sql->quote(...);
        $rows = $this->sql->fetch('SELECT COUNT(*) AS ' . $q('n') . ' FROM ' . $q('sis_admission_documents')
            . ' WHERE ' . $q('person_id') . ' = ? AND ' . $q('status') . ' <> ?', [$person->value, 'purged'], 1);
        return (int) $rows[0]['n'];
    }
    public function add(array $row): void
    {
        $this->sql->insert('sis_admission_documents', $row);
    }
    public function lock(EntityId $id): void
    {
        $this->sql->lock('sis_admission_documents', $id->value, 'version');
    }
    public function change(EntityId $id, int $version, array $values): void
    {
        $affected = $this->sql->update(
            'sis_admission_documents',
            $values + ['version' => $version + 1],
            ['id' => $id->value, 'version' => $version]
        );
        if ($affected !== 1) {
            throw new ConcurrentModificationException('Reload the document before continuing.');
        }
    }
    public function scanCandidates(string $at, string $stale, int $limit, bool $scan = true): array
    {
        $q = $this->sql->quote(...);
        $table = $q('sis_admission_documents');
        // Skip preserved cleanup work so a held file cannot starve unrelated cleanup/scanning.
        // The worker independently authenticates current hold metadata under the person lock.
        $rows = $this->sql->fetch(
            'SELECT d.* FROM ' . $table . ' d WHERE d.' . $q('status') . ' = ? AND NOT EXISTS ('
            . 'SELECT h.' . $q('id') . ' FROM ' . $q('sis_admission_document_holds') . ' h WHERE h.'
            . $q('person_id') . ' = d.' . $q('person_id') . ' AND h.' . $q('active') . ' = 1 AND (h.'
            . $q('application_id') . ' IS NULL OR h.' . $q('application_id') . ' = d.' . $q('application_id')
            . ')) ORDER BY d.' . $q('id'),
            ['purging'],
            $limit,
        );
        if (!$scan || count($rows) >= $limit) {
            return $rows;
        }
        return [...$rows, ...$this->sql->fetch(
            'SELECT * FROM ' . $table . ' WHERE ('
            . $q('status') . ' = ? AND ' . $q('scan_after') . ' <= ?) OR (' . $q('status') . ' = ? AND '
            . $q('scan_after') . ' <= ?) ORDER BY ' . $q('scan_after') . ', ' . $q('id'),
            ['quarantined', $at, 'scanning', $stale],
            $limit - count($rows)
        )];
    }

    public function storageCandidates(?EntityId $after, int $limit): array
    {
        if ($limit < 1 || $limit > 4) {
            throw new \InvalidArgumentException('Use a bounded document placement page.');
        }
        $q = $this->sql->quote(...);
        return $this->sql->fetch(
            'SELECT * FROM ' . $q('sis_admission_documents')
            . ' WHERE ' . $q('status') . ' <> ?'
            . ($after === null ? '' : ' AND ' . $q('id') . ' > ?') . ' ORDER BY ' . $q('id'),
            $after === null ? ['purged'] : ['purged', $after->value],
            $limit
        );
    }
}
