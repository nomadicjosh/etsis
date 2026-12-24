<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Registration\Repository\RegistrationUpdatesRepository;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlRegistrationUpdatesRepository implements RegistrationUpdatesRepository
{
    public function __construct(private SqlRecords $sql)
    {
    }

    public function record(array $reference): void
    {
        $emails = new SqlNotificationEmailRepository($this->sql);
        $earlier = $this->sql->rows('sis_registration_updates', ['entry_id' => $reference['entry_id']], 2);
        if (count($earlier) > 1) {
            throw new \Domain\Shared\EventSourcing\CorruptHistoryException();
        }
        $earlier = $earlier[0] ?? null;
        if ($earlier !== null && $earlier['owner_user_id'] === $reference['owner_user_id']) {
            // One notice per request: a seat offer notice is replaced by that offer's later outcome.
            $emails->forget('waitlist', new EntityId($earlier['id']));
            $this->sql->update('sis_registration_updates', [
                'operation_id' => $reference['operation_id'],
                'revision' => $reference['revision'],
                'status' => $reference['status'],
                'recorded_at' => $reference['recorded_at'],
                'read_at' => null,
            ], ['id' => $earlier['id'], 'entry_id' => $reference['entry_id']]);
            $emails->enqueue('waitlist', ['id' => $earlier['id']] + $reference);
            return;
        }
        if ($earlier !== null) {
            return; // A notice stays pinned to its original account and is never transferred or replaced.
        }
        $this->sql->insert('sis_registration_updates', $reference);
        $emails->enqueue('waitlist', $reference);
    }

    private function from(): string
    {
        $q = $this->sql->quote(...);
        return ' FROM ' . $q('sis_registration_updates') . ' n JOIN ' . $q('sis_students') . ' s ON s.'
        . $q('id') . ' = n.' . $q('student_id') . ' AND s.' . $q('person_id') . ' = n.' . $q('person_id')
        . ' JOIN ' . $q('sis_persons') . ' p ON p.' . $q('id') . ' = n.' . $q('person_id')
        . ' JOIN ' . $q('sis_waitlist_entries') . ' e ON e.' . $q('id') . ' = n.' . $q('entry_id')
        . ' AND e.' . $q('section_id') . ' = n.' . $q('section_id')
        . ' AND e.' . $q('student_id') . ' = n.' . $q('student_id')
        . ' AND e.' . $q('person_id') . ' = n.' . $q('person_id')
        . ' AND (e.' . $q('status') . ' = n.' . $q('status') . ' OR (n.' . $q('status')
        . " = 'offered' AND e." . $q('status') . " = 'active'))"
        . ' JOIN ' . $q('sis_sections') . ' c ON c.' . $q('id') . ' = n.' . $q('section_id')
        . ' JOIN ' . $q('sis_courses') . ' g ON g.' . $q('id') . ' = c.' . $q('course_id')
        . ' JOIN ' . $q('sis_terms') . ' t ON t.' . $q('id') . ' = c.' . $q('term_id');
    }

    private function ownerWhere(): string
    {
        $q = $this->sql->quote(...);
        return 'n.' . $q('owner_user_id') . ' = ? AND p.' . $q('owner_user_id') . ' = ? AND n.'
        . $q('person_id') . ' = ?';
    }

    public function page(
        EntityId $owner,
        EntityId $person,
        bool $unreadOnly,
        ?string $afterAt = null,
        ?EntityId $after = null,
    ): array {
        $q = $this->sql->quote(...);
        $where = [$this->ownerWhere()];
        $args = [$owner->value, $owner->value, $person->value];
        if ($unreadOnly) {
            $where[] = 'n.' . $q('read_at') . ' IS NULL';
        }
        if ($afterAt !== null && $after !== null) {
            $where[] = '(n.' . $q('recorded_at') . ' < ? OR (n.' . $q('recorded_at')
            . ' = ? AND n.' . $q('id') . ' < ?))';
            array_push($args, $afterAt, $afterAt, $after->value);
        }
        $fields = array_map(
            static fn (string $f): string => 'n.' . $q($f),
            ['id', 'student_id', 'person_id', 'section_id', 'entry_id', 'operation_id',
                'revision', 'status', 'recorded_at', 'read_at'],
        );
        return $this->sql->fetch(
            'SELECT ' . implode(', ', $fields)
            . ', g.' . $q('code') . ' AS ' . $q('course_code') . ', g.' . $q('title') . ' AS ' . $q('course_title')
            . ', c.' . $q('code') . ' AS ' . $q('section_code') . ', t.' . $q('code') . ' AS ' . $q('term_code')
            . $this->from() . ' WHERE ' . implode(' AND ', $where)
            . ' ORDER BY n.' . $q('recorded_at') . ' DESC, n.' . $q('id') . ' DESC',
            $args,
            21,
        );
    }

    public function owned(EntityId $owner, EntityId $person, EntityId $notice): ?array
    {
        $q = $this->sql->quote(...);
        return $this->sql->fetch(
            'SELECT n.*' . $this->from() . ' WHERE ' . $this->ownerWhere() . ' AND n.' . $q('id') . ' = ?',
            [$owner->value, $owner->value, $person->value, $notice->value],
            1,
        )[0] ?? null;
    }

    public function lock(EntityId $notice): void
    {
        $this->sql->lock('sis_registration_updates', $notice->value, 'revision');
    }

    public function delete(EntityId $owner, EntityId $person, EntityId $notice): void
    {

        $noticeRow = $this->sql->rows('sis_registration_updates', [
            'id' => $notice->value, 'owner_user_id' => $owner->value,
        ], 1)[0] ?? null;
        if ($noticeRow !== null) {
            (new SqlNotificationEmailRepository($this->sql))->forget('waitlist', $notice);
        }
        $q = $this->sql->quote(...);
        $this->sql->execute(
            'DELETE FROM ' . $q('sis_registration_updates') . ' WHERE ' . $q('id')
            . ' = ? AND ' . $q('owner_user_id') . ' = ? AND ' . $q('person_id') . ' = ?',
            [$notice->value, $owner->value, $person->value],
        );
    }

    public function markRead(EntityId $owner, EntityId $notice, string $at): void
    {

        $noticeRow = $this->sql->rows('sis_registration_updates', [
            'id' => $notice->value, 'owner_user_id' => $owner->value,
        ], 1)[0] ?? null;
        if ($noticeRow !== null) {
            (new SqlNotificationEmailRepository($this->sql))->forget('waitlist', $notice);
        }
        $q = $this->sql->quote(...);
        $this->sql->execute(
            'UPDATE ' . $q('sis_registration_updates') . ' SET ' . $q('read_at') . ' = ? WHERE '
            . $q('id') . ' = ? AND ' . $q('owner_user_id') . ' = ? AND ' . $q('read_at') . ' IS NULL',
            [$at, $notice->value, $owner->value],
        );
    }
}
