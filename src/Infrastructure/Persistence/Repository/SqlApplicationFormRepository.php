<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Admissions\ApplicationForm;
use Domain\Admissions\Repository\ApplicationFormRepository;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlApplicationFormRepository implements ApplicationFormRepository
{
    public function __construct(private SqlRecords $sql)
    {
    }

    public function get(EntityId $id): ApplicationForm
    {
        $row = $this->sql->one("sis_application_forms", ["id" => $id->value]);

        return new ApplicationForm(
            $id,
            $row["program_id"] === null ? null : new EntityId($row["program_id"]),
            $row["name"],
            json_decode($row["fields_json"], true, flags: JSON_THROW_ON_ERROR),
            $row["status"],
            (int) $row["version"],
            $row['academic_level_id'] === null ? null : new EntityId($row['academic_level_id']),
            $row['layout_json'] === null ? [] : json_decode($row['layout_json'], true, flags: JSON_THROW_ON_ERROR),
        );
    }

    public function active(EntityId $program): ApplicationForm
    {
        $bindings = $this->sql->rows('sis_program_forms', ['program_id' => $program->value], 1);
        if ($bindings !== []) {
            return $this->boundForm($bindings[0]['form_id'], 'program', $program->value);
        }
        $classes = $this->sql->rows('sis_program_details', ['id' => $program->value], 1);
        $level = $classes[0]['academic_level_id'] ?? null;
        if ($level === null) {
            throw new \Domain\Shared\Exception\RecordNotFoundException('No application form is enabled.');
        }
        $binding = $this->sql->one('sis_level_forms', ['academic_level_id' => $level]);
        return $this->boundForm($binding['form_id'], 'academic_level', $level);
    }

    private function boundForm(string $id, string $kind, string $target): ApplicationForm
    {
        $form = $this->get(new EntityId($id));
        if ($form->status !== 'published' || $form->targetKind() !== $kind || $form->targetId()->value !== $target) {
            throw new \Domain\Shared\EventSourcing\CorruptHistoryException();
        }
        return $form;
    }

    public function save(ApplicationForm $form, ?int $expectedVersion): void
    {
        $data = [
            "program_id" => $form->programId?->value,
            'academic_level_id' => $form->academicLevelId?->value,
            "name" => $form->name,
            "fields_json" => json_encode($form->fields, JSON_THROW_ON_ERROR),
            'layout_json' => $form->layout === [] ? null : json_encode($form->layout, JSON_THROW_ON_ERROR),
            "status" => $form->status,
            "version" => $form->version,
        ];
        if ($expectedVersion === null) {
            $this->sql->insert("sis_application_forms", ["id" => $form->id->value] + $data);
        } elseif (
            $this->sql->update("sis_application_forms", $data, [
                "id" => $form->id->value,
                "version" => $expectedVersion,
                "status" => "draft",
            ]) !== 1
        ) {
            throw new ConcurrentModificationException("This application form has changed.");
        }
    }

    public function publish(ApplicationForm $form): void
    {
        if (
            $this->sql->update(
                "sis_application_forms",
                ["status" => "published", "version" => $form->version + 1],
                ["id" => $form->id->value, "version" => $form->version, "status" => "draft"],
            ) !== 1
        ) {
            throw new ConcurrentModificationException("This application form has changed.");
        }
        $level = $form->academicLevelId !== null;
        if ($level) {
            $this->disableLevel($form->targetId(), null);
        } else {
            $this->disable($form->targetId(), null);
        }
        $this->sql->insert($level ? 'sis_level_forms' : 'sis_program_forms', [
            "id" => EntityId::generate()->value,
            ($level ? 'academic_level_id' : 'program_id') => $form->targetId()->value,
            "form_id" => $form->id->value,
        ]);
    }

    public function disable(EntityId $program, ?EntityId $expectedForm): void
    {
        $this->removeBinding('sis_program_forms', 'program_id', $program, $expectedForm);
    }

    public function lockProgram(EntityId $program): void
    {
        $this->sql->lock("sis_programs", $program->value, "id");
    }

    public function lockLevel(EntityId $level): void
    {
        $this->sql->lock('sis_catalog_classifications', $level->value, 'id');
        $this->sql->one('sis_catalog_classifications', ['id' => $level->value, 'kind' => 'academic_level']);
    }

    public function disableLevel(EntityId $level, ?EntityId $expectedForm): void
    {
        $this->removeBinding('sis_level_forms', 'academic_level_id', $level, $expectedForm);
    }

    private function removeBinding(string $table, string $key, EntityId $target, ?EntityId $expectedForm): void
    {
        $q = $this->sql->quote(...);
        $params = [$target->value];
        $where = $q($key) . ' = ?';
        if ($expectedForm !== null) {
            $where .= ' AND ' . $q('form_id') . ' = ?';
            $params[] = $expectedForm->value;
        }
        $removed = $this->sql->execute('DELETE FROM ' . $q($table) . ' WHERE ' . $where, $params);
        if ($expectedForm !== null && $removed !== 1) {
            throw new ConcurrentModificationException(
                'The enabled form changed. Refresh the form library before removing a default.'
            );
        }
    }

    public function levels(): array
    {
        $q = $this->sql->quote(...);
        return $this->sql->fetch('SELECT ' . $q('id') . ', ' . $q('code') . ', ' . $q('title')
            . ' FROM ' . $q('sis_catalog_classifications') . ' WHERE ' . $q('kind') . ' = ? AND '
            . $q('active') . ' = ? ORDER BY ' . $q('code'), ['academic_level', 1], 100);
    }

    public function listing(string $search = '', string $state = 'all', ?EntityId $after = null): array
    {
        $q = $this->sql->quote(...);
        $conditions = [];
        $parameters = [];
        if ($search !== '') {
            $pattern = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search)) . '%';
            $fields = ['f.' . $q('name'), 'p.' . $q('code'), 'p.' . $q('title'),
                'c.' . $q('code'), 'c.' . $q('title')];
            $conditions[] = '(' . implode(' OR ', array_map(
                static fn(string $field): string => 'LOWER(' . $field . ") LIKE ? ESCAPE '!'",
                $fields,
            )) . ')';
            array_push($parameters, ...array_fill(0, count($fields), $pattern));
        }
        if ($state === 'enabled') {
            $conditions[] = 'COALESCE(b.' . $q('form_id') . ', l.' . $q('form_id') . ') IS NOT NULL';
        } elseif ($state !== 'all') {
            $conditions[] = 'f.' . $q('status') . ' = ?';
            $parameters[] = $state;
        }
        if ($after !== null) {
            $conditions[] = 'f.' . $q('id') . ' < ?';
            $parameters[] = $after->value;
        }
        $items = $this->sql->fetch(
            'SELECT f.' . $q('id') . ', f.' . $q('name') . ', f.' . $q('program_id')
            . ', f.' . $q('academic_level_id') . ', f.' . $q('status') . ', f.' . $q('version')
            . ', COALESCE(p.' . $q('code') . ', c.' . $q('title') . ') AS ' . $q('program')
            . ', COALESCE(b.' . $q('form_id') . ', l.' . $q('form_id') . ') AS ' . $q('enabled_id')
            . ' FROM ' . $q('sis_application_forms') . ' f LEFT JOIN ' . $q('sis_programs') . ' p ON p.'
            . $q('id') . ' = f.' . $q('program_id') . ' LEFT JOIN ' . $q('sis_catalog_classifications')
            . ' c ON c.' . $q('id') . ' = f.' . $q('academic_level_id') . ' LEFT JOIN '
            . $q('sis_program_forms') . ' b ON b.' . $q('form_id') . ' = f.' . $q('id')
            . ' AND b.' . $q('program_id') . ' = f.' . $q('program_id')
            . ' AND f.' . $q('status') . " = 'published' LEFT JOIN "
            . $q('sis_level_forms') . ' l ON l.' . $q('form_id') . ' = f.' . $q('id')
            . ' AND l.' . $q('academic_level_id') . ' = f.' . $q('academic_level_id')
            . ' AND f.' . $q('status') . " = 'published'"
            . ($conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions))
            . ' ORDER BY f.' . $q('id') . ' DESC',
            $parameters,
            21,
        );
        $more = count($items) > 20;
        if ($more) {
            array_pop($items);
        }
        return ['items' => $items, 'next_after' => $more ? $items[array_key_last($items)]['id'] : null];
    }

    public function submission(EntityId $id): ?array
    {
        return $this->sql->rows("sis_form_submissions", ["id" => $id->value], 1)[0] ?? null;
    }

    public function submissionForApplication(EntityId $application): ?array
    {
        return $this->sql->rows("sis_form_submissions", ["application_id" => $application->value], 1)[0] ??
        null;
    }

    public function submissionId(EntityId $application): ?EntityId
    {
        $q = $this->sql->quote(...);
        $rows = $this->sql->fetch(
            'SELECT ' . $q('id') . ' FROM ' . $q('sis_form_submissions') . ' WHERE ' . $q('application_id') . ' = ?',
            [$application->value],
            2,
        );
        if (count($rows) > 1) {
            throw new \DomainException('Resolve conflicting submission references before reviewing this application.');
        }
        return $rows === [] ? null : new EntityId($rows[0]['id']);
    }

    public function applicationLabels(EntityId $application): array
    {
        $q = $this->sql->quote(...);
        return $this->sql->fetch(
            "SELECT p." .
                $q("code") .
                " AS " .
                $q("program_code") .
                ", p." .
                $q("title") .
                " AS " .
                $q("program_title") .
                ", t." .
                $q("code") .
                " AS " .
                $q("term_code") .
                " FROM " .
                $q("sis_applications") .
                " a JOIN " .
                $q("sis_programs") .
                " p ON p." .
                $q("id") .
                " = a." .
                $q("program_id") .
                " JOIN " .
                $q("sis_terms") .
                " t ON t." .
                $q("id") .
                " = a." .
                $q("entry_term_id") .
                " WHERE a." .
                $q("id") .
                " = ?",
            [$application->value],
            1,
        )[0];
    }

    public function storeSubmission(
        EntityId $id,
        EntityId $form,
        EntityId $application,
        EntityId $owner,
        string $encrypted,
        string $fingerprint,
    ): void {
        try {
            $this->sql->transaction(function () use ($id, $form, $application, $owner, $encrypted, $fingerprint): void {
                $this->sql->insert("sis_form_submissions", [
                    "id" => $id->value,
                    "form_id" => $form->value,
                    "application_id" => $application->value,
                    "owner_user_id" => $owner->value,
                    "encrypted_answers" => $encrypted,
                    "fingerprint" => $fingerprint,
                ]);
                $this->sql->insert('sis_form_submission_copies', [
                    'id' => $id->value, 'sealed_data' => $encrypted,
                ]);
            });
        } catch (\PDOException $error) {
            if (in_array((string) $error->getCode(), ["23000", "23505"], true)) {
                throw new \Domain\Shared\Exception\ConcurrentModificationException(
                    "This submission identity is unavailable. Start a new submission.",
                );
            }
            throw $error;
        }
    }
}
