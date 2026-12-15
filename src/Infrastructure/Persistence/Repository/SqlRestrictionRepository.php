<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use DateTimeImmutable;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\DateRange;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Repository\RestrictionRepository;
use Domain\Student\Restriction;
use Infrastructure\Persistence\SqlRecords;
use PDOException;

final readonly class SqlRestrictionRepository implements RestrictionRepository
{
    public function __construct(private SqlRecords $sql)
    {
    }

    public function lockPerson(EntityId $person): void
    {
        $this->sql->lock('sis_persons', $person->value, 'id');
    }

    public function lock(EntityId $restriction): void
    {
        $this->sql->lock('sis_restrictions', $restriction->value, 'id');
    }

    public function find(EntityId $restriction): ?Restriction
    {
        $row = $this->sql->rows('sis_restrictions', ['id' => $restriction->value], 1)[0] ?? null;
        if ($row === null) {
            return null;
        }

        return new Restriction(
            $restriction,
            new EntityId($row['person_id']),
            $row['code'],
            (int) $row['severity'],
            new DateRange(
                new DateTimeImmutable($row['starts_on']),
                $row['ends_on'] === null ? null : new DateTimeImmutable($row['ends_on'])
            ),
            (bool) $row['blocks_staff']
        );
    }

    public function add(Restriction $restriction): void
    {
        $this->insert('sis_restrictions', ['id' => $restriction->id->value,
            'person_id' => $restriction->personId->value,
            'code' => $restriction->code, 'severity' => $restriction->severity,
            'starts_on' => $restriction->dates->start->format('Y-m-d'),
            'ends_on' => $restriction->dates->end?->format('Y-m-d'),
            'blocks_staff' => (int) $restriction->blocksStaffRegistration]);
    }

    public function setEnd(EntityId $restriction, string $on): void
    {
        $this->sql->update('sis_restrictions', ['ends_on' => $on], ['id' => $restriction->value]);
    }

    /** @param list<string>|null $offices */
    public function page(EntityId $person, ?EntityId $after, int $limit, ?array $offices = null): array
    {
        $q = $this->sql->quote(...);
        [$scope, $parameters] = $this->scope($offices);
        return $this->sql->fetch(
            'SELECT r.*, x.' . $q('office_id') . ', o.' . $q('name') . ' AS '
            . $q('office_name') . ' FROM ' . $q('sis_restrictions') . ' r LEFT JOIN '
            . $q('sis_restriction_offices') . ' x ON x.' . $q('id') . ' = r.' . $q('id')
            . ' LEFT JOIN ' . $q('sis_offices') . ' o ON o.' . $q('id') . ' = x.' . $q('office_id')
            . ' WHERE r.' . $q('person_id') . ' = ?' . $scope
            . ($after === null ? '' : ' AND r.' . $q('id') . ' < ?') . ' ORDER BY r.' . $q('id') . ' DESC',
            [...[$person->value], ...$parameters, ...($after === null ? [] : [$after->value])],
            $limit
        );
    }

    public function queue(
        ?array $offices,
        ?EntityId $after,
        string $search,
        int $limit,
        string $assignment = 'all',
        ?EntityId $actor = null,
        ?string $dueOn = null,
    ): array {
        $q = $this->sql->quote(...);
        [$scope, $parameters] = $this->scope($offices);
        $sql = 'SELECT r.*, p.' . $q('given_name') . ', p.' . $q('family_name') . ', i.' . $q('institutional_id')
        . ', s.' . $q('id') . ' AS ' . $q('student_id')
        . ', x.' . $q('office_id') . ', o.' . $q('name') . ' AS ' . $q('office_name')
        . ', x.' . $q('assigned_user_id') . ', x.' . $q('follow_up_on')
        . ', a.' . $q('first_name') . ' AS ' . $q('assignee_first_name')
        . ', a.' . $q('last_name') . ' AS ' . $q('assignee_last_name')
        . ' FROM ' . $q('sis_restrictions') . ' r JOIN ' . $q('sis_persons') . ' p ON p.' . $q('id')
        . ' = r.' . $q('person_id') . ' LEFT JOIN ' . $q('sis_students') . ' s ON s.' . $q('person_id')
        . ' = p.' . $q('id') . ' LEFT JOIN ' . $q('sis_person_identifiers') . ' i ON i.' . $q('person_id')
        . ' = p.' . $q('id') . ' LEFT JOIN ' . $q('sis_restriction_offices') . ' x ON x.' . $q('id')
        . ' = r.' . $q('id') . ' LEFT JOIN ' . $q('sis_offices') . ' o ON o.' . $q('id')
        . ' = x.' . $q('office_id') . ' LEFT JOIN ' . $q('users') . ' a ON a.' . $q('user_id')
        . ' = x.' . $q('assigned_user_id') . ' WHERE 1 = 1' . $scope;
        if ($assignment === 'mine') {
            if ($actor === null) {
                throw new \InvalidArgumentException('The current actor is required for assigned work.');
            }
            $sql .= ' AND x.' . $q('assigned_user_id') . ' = ?';
            $parameters[] = $actor->value;
        } elseif ($assignment === 'unassigned') {
            $sql .= ' AND x.' . $q('assigned_user_id') . ' IS NULL';
        }
        if ($dueOn !== null) {
            $sql .= ' AND x.' . $q('follow_up_on') . ' <= ?';
            $parameters[] = $dueOn;
        }
        if ($search !== '') {
            $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search)) . '%';
            $sql .= ' AND (LOWER(p.' . $q('given_name') . ") LIKE ? ESCAPE '!' OR LOWER(p." . $q('family_name')
            . ") LIKE ? ESCAPE '!' OR LOWER(i." . $q('institutional_id') . ") LIKE ? ESCAPE '!')";
            array_push($parameters, $like, $like, $like);
        }
        if ($after !== null) {
            $sql .= ' AND r.' . $q('id') . ' < ?';
            $parameters[] = $after->value;
        }
        return $this->sql->fetch($sql . ' ORDER BY r.' . $q('id') . ' DESC', $parameters, $limit);
    }

    /** @param list<string>|null $offices
     * @return array{string,list<string>} */
    private function scope(?array $offices): array
    {
        if ($offices === null) {
            return ['', []];
        }
        if ($offices === []) {
            return [' AND 1 = 0', []];
        }
        return [' AND x.' . $this->sql->quote('office_id') . ' IN ('
            . implode(',', array_fill(0, count($offices), '?')) . ')', $offices];
    }

    public function note(EntityId $id): ?array
    {
        return $this->sql->rows('sis_restriction_notes', ['id' => $id->value], 1)[0] ?? null;
    }

    public function noteCount(EntityId $restriction): int
    {
        $q = $this->sql->quote(...);
        return (int) $this->sql->fetch(
            'SELECT COUNT(*) AS ' . $q('note_count') . ' FROM '
            . $q('sis_restriction_notes') . ' WHERE ' . $q('restriction_id') . ' = ?',
            [$restriction->value],
            1
        )[0]['note_count'];
    }

    public function addNote(
        EntityId $id,
        EntityId $restriction,
        EntityId $actor,
        #[\SensitiveParameter] string $encrypted,
        string $createdAt
    ): void {
        $this->insert('sis_restriction_notes', ['id' => $id->value, 'restriction_id' => $restriction->value,
            'actor_id' => $actor->value, 'encrypted_content' => $encrypted, 'created_at' => $createdAt]);
    }

    public function notes(EntityId $restriction, ?EntityId $after, int $limit): array
    {
        $q = $this->sql->quote(...);
        return $this->sql->fetch(
            'SELECT n.' . $q('id') . ', n.' . $q('actor_id') . ', n.' . $q('created_at')
            . ', n.' . $q('encrypted_content') . ', u.' . $q('first_name') . ' AS ' . $q('actor_given_name')
            . ', u.' . $q('last_name') . ' AS ' . $q('actor_family_name') . ' FROM ' . $q('sis_restriction_notes')
            . ' n JOIN ' . $q('users') . ' u ON u.' . $q('user_id') . ' = n.' . $q('actor_id')
            . ' WHERE n.' . $q('restriction_id') . ' = ?' . ($after === null ? '' : ' AND n.' . $q('id') . ' < ?')
            . ' ORDER BY n.' . $q('id') . ' DESC',
            $after === null ? [$restriction->value] : [$restriction->value, $after->value],
            $limit
        );
    }

    /** @param array<string, scalar|null> $data */
    private function insert(string $table, #[\SensitiveParameter] array $data): void
    {
        try {
            $this->sql->insert($table, $data);
        } catch (PDOException $error) {
            if (in_array((string) $error->getCode(), ['23000', '23505'], true)) {
                throw new ConcurrentModificationException('Operation ID already in use. Reload before retrying.');
            }
            throw $error;
        }
    }
}
