<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Gradebook\Repository\GradeCertificationViews;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlGradeCertificationViews implements GradeCertificationViews
{
    public const string TABLE = 'sis_grade_certification_views';

    public function __construct(private SqlRecords $sql)
    {
    }

    public function add(#[\SensitiveParameter] array $summary): void
    {
        $this->sql->insert(self::TABLE, $summary);
    }

    public function page(EntityId $section, int $before): array
    {
        $q = $this->sql->quote(...);
        return $this->sql->fetch(
            'SELECT * FROM ' . $q(self::TABLE) . ' WHERE ' . $q('section_id') . ' = ?'
            . ($before === 0 ? '' : ' AND ' . $q('position') . ' < ?')
            . ' ORDER BY ' . $q('position') . ' DESC, ' . $q('id'),
            $before === 0 ? [$section->value] : [$section->value, $before],
            11,
        );
    }
}
