<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Communications\Service\MessageCipher;
use Domain\EnrollmentAgreement\Repository\AgreementRepository;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlAgreementRepository implements AgreementRepository
{
    public function __construct(private SqlRecords $sql, private MessageCipher $cipher)
    {
    }

    private function table(bool $template): string
    {
        return $template ? 'sis_agreement_templates' : 'sis_student_agreements';
    }

    public function find(bool $template, EntityId $id): ?array
    {
        return $this->sql->rows($this->table($template), ['id' => $id->value], 1)[0] ?? null;
    }

    public function save(bool $template, EntityId $id, array $data, int $expected): void
    {
        if ($expected === 0) {
            $this->sql->insert($this->table($template), ['id' => $id->value] + $data);
        } elseif (
            $this->sql->update(
                $this->table($template),
                $data,
                ['id' => $id->value, 'version' => $expected]
            ) !== 1
        ) {
            throw new ConcurrentModificationException();
        }
    }

    public function page(
        bool $templates,
        ?EntityId $student = null,
        ?EntityId $after = null,
        ?EntityId $term = null,
        bool $currentRead = false
    ): array {
        $q = $this->sql->quote(...);
        $where = [];
        $params = [];
        if (!$templates) {
            $where[] = $q('student_id') . ' = ?';
            $params[] = $student?->value ?? throw new \InvalidArgumentException();
        }
        if (!$templates && $term !== null) {
            $where[] = $q('term_id') . ' = ?';
            $params[] = $term->value;
        }
        if ($after !== null) {
            $where[] = $q('id') . ' > ?';
            $params[] = $after->value;
        }
        $filter = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);
        $query = 'SELECT * FROM ' . $q($this->table($templates)) . $filter . ' ORDER BY ' . $q('id');
        if ($currentRead && $this->sql->driver() === 'mysql') {
            // Replacement checks run under the student lock. Read past any earlier MySQL snapshot.
            return $this->sql->fetch($query . ' LIMIT 21 FOR UPDATE', $params);
        }
        return $this->sql->fetch($query, $params, 21);
    }

    public function termLabel(EntityId $term): string
    {
        return $this->sql->one('sis_terms', ['id' => $term->value])['code'];
    }

    public function terms(?EntityId $after = null): array
    {
        $q = $this->sql->quote(...);
        return $this->sql->fetch(
            'SELECT ' . $q('id') . ', ' . $q('code') . ' FROM ' . $q('sis_terms')
            . ($after === null ? '' : ' WHERE ' . $q('id') . ' > ?') . ' ORDER BY ' . $q('id'),
            $after === null ? [] : [$after->value],
            21
        );
    }

    public function storeDocument(EntityId $agreement, string $kind, #[\SensitiveParameter] string $content): void
    {
        if (!in_array($kind, ['html', 'pdf'], true) || $content === '' || strlen($content) > 1048576) {
            throw new CorruptHistoryException();
        }
        foreach (str_split($content, 20000) as $part => $bytes) {
            $this->sql->insert('sis_agreement_documents', ['id' => EntityId::generate()->value,
                'agreement_id' => $agreement->value, 'kind' => $kind, 'part' => $part,
                'ciphertext' => $this->cipher->seal($bytes)]);
        }
    }

    public function document(EntityId $agreement, string $kind): string
    {
        $q = $this->sql->quote(...);
        $rows = $this->sql->fetch(
            'SELECT * FROM ' . $q('sis_agreement_documents') . ' WHERE '
            . $q('agreement_id') . ' = ? AND ' . $q('kind') . ' = ? ORDER BY ' . $q('part'),
            [$agreement->value, $kind],
            54
        );
        if ($rows === [] || count($rows) > 53) {
            throw new CorruptHistoryException();
        }
        $content = '';
        foreach ($rows as $index => $row) {
            $part = $this->cipher->open($row['ciphertext']);
            if ((int) $row['part'] !== $index || strlen($part) > 20000 || $part === '') {
                throw new CorruptHistoryException();
            }
            $content .= $part;
        }
        if (strlen($content) > 1048576) {
            throw new CorruptHistoryException();
        }
        return $content;
    }
}
