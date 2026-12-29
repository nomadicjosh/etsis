<?php

declare(strict_types=1);

namespace Infrastructure\Persistence;

/** Shared SQL for "is an assigned instructor of this section": the primary or a current additional instructor. */
final readonly class SectionInstructorSql
{
    public function __construct(private SqlRecords $sql)
    {
    }

    /**
     * A condition true when the bound account teaches the section given by the column expression. The caller binds
     * the account identifier twice, in order.
     */
    public function teaches(string $sectionAlias): string
    {
        $q = $this->sql->quote(...);
        return '(' . $sectionAlias . '.' . $q('faculty_user_id') . ' = ? OR EXISTS (SELECT 1 FROM '
        . $q('sis_section_instructors') . ' ssi WHERE ssi.' . $q('section_id') . ' = ' . $sectionAlias . '.'
        . $q('id') . ' AND ssi.' . $q('user_id') . ' = ? AND ssi.' . $q('removed_at') . ' IS NULL))';
    }

    /** @return list<string> Current additional instructor accounts of a section, in account order. */
    public function additional(string $section): array
    {
        $q = $this->sql->quote(...);
        return array_map('strval', array_column($this->sql->fetch(
            'SELECT ' . $q('user_id') . ' FROM ' . $q('sis_section_instructors') . ' WHERE ' . $q('section_id')
            . ' = ? AND ' . $q('removed_at') . ' IS NULL ORDER BY ' . $q('user_id'),
            [$section],
            21,
        ), 'user_id'));
    }
}
