<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Portal\Repository\CampusRepository;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlCampusRepository implements CampusRepository
{
    public function __construct(
        private SqlRecords $sql,
        private \Domain\Shared\Service\Clock $clock,
        private \Domain\Portal\Service\ContentMarkup $markup,
    ) {
    }

    public function searchTerms(string $code, ?EntityId $after = null): array
    {
        $q = $this->sql->quote(...);
        $pattern = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($code)) . '%';
        return $this->sql->fetch(
            'SELECT ' . $q('id') . ', ' . $q('code') . ' FROM ' . $q('sis_terms')
            . ' WHERE LOWER(' . $q('code') . ") LIKE ? ESCAPE '!'"
            . ($after === null ? '' : ' AND ' . $q('id') . ' > ?')
            . ' ORDER BY ' . $q('id'),
            $after === null ? [$pattern] : [$pattern, $after->value],
            21,
        );
    }

    public function terms(?EntityId $include = null): array
    {
        $q = $this->sql->quote(...);
        $select = 'SELECT ' . implode(', ', array_map($q, ['id', 'code', 'starts_on', 'ends_on'])) .
        ' FROM ' . $q('sis_terms');
        $terms = $this->sql->fetch(
            $select . ' ORDER BY ' . $q('starts_on') . ' DESC, ' . $q('id') . ' DESC',
            [],
            100,
        );
        if ($include !== null && !in_array($include->value, array_column($terms, 'id'), true)) {
            $linked = $this->sql->fetch($select . ' WHERE ' . $q('id') . ' = ?', [$include->value], 1);
            return [...$terms, ...$linked];
        }
        return $terms;
    }

    public function programs(string $search = "", ?EntityId $after = null): array
    {
        $q = $this->sql->quote(...);
        $where = [];
        $params = [];
        if ($search !== "") {
            $pattern = "%" . str_replace(["!", "%", "_"], ["!!", "!%", "!_"], mb_strtolower($search)) . "%";
            $where[] =
            "(LOWER(p." .
            $q("code") .
            ") LIKE ? ESCAPE '!' OR LOWER(p." .
            $q("title") .
            ") LIKE ? ESCAPE '!' OR p." .
            $q("id") .
            " = ?)";
            array_push($params, $pattern, $pattern, $search);
        }
        if ($after !== null) {
            $where[] = "p." . $q("id") . " > ?";
            $params[] = $after->value;
        }
        return $this->sql->fetch(
            "SELECT p." .
                $q("id") .
                ", p." .
                $q("code") .
                ", p." .
                $q("title") .
                ", COALESCE(f." . $q('form_id') . ', l.' . $q('form_id') . ') AS ' . $q('form_id') .
                " FROM " .
                $q("sis_programs") .
                " p LEFT JOIN " .
                $q("sis_program_forms") .
                " f ON f." .
                $q("program_id") .
                " = p." .
                $q("id") .
                ' LEFT JOIN ' . $q('sis_program_details') . ' c ON c.' . $q('id') . ' = p.' . $q('id')
                . ' LEFT JOIN ' . $q('sis_level_forms') . ' l ON l.' . $q('academic_level_id')
                . ' = c.' . $q('academic_level_id') .
                ($where === [] ? "" : " WHERE " . implode(" AND ", $where)) .
                " ORDER BY p." .
                $q("id"),
            $params,
            100,
        );
    }

    public function sections(
        ?EntityId $term,
        string $search,
        ?EntityId $after,
        ?EntityId $courseId = null,
        ?EntityId $sectionId = null,
    ): array {
        $q = $this->sql->quote(...);
        $course = new \Infrastructure\Persistence\SectionCourseSql($this->sql);
        $code = $course->value("code", "c." . $q("code"));
        $title = $course->value("title", "c." . $q("title"));
        $credits = $course->creditUnits("s", "c." . $q("credits_milli"));
        $description = $course->value("description", "x." . $q("published_description"));
        $courseNumber = $course->value('course_number', 'x.' . $q('published_course_number'));
        $numberRecorded = $course->value('number_recorded', 'x.' . $q('published_number_recorded'));
        $where = ["s." . $q("active") . " = 1", "c." . $q("active") . " = 1"];
        $params = [];
        if ($courseId !== null) {
            $where[] = 's.' . $q('course_id') . ' = ?';
            $params[] = $courseId->value;
        }
        if ($sectionId !== null) {
            $where[] = 's.' . $q('id') . ' = ?';
            $params[] = $sectionId->value;
        }
        if ($term !== null) {
            $where[] = "s." . $q("term_id") . " = ?";
            $params[] = $term->value;
        }
        if ($after !== null) {
            $where[] = "s." . $q("id") . " < ?";
            $params[] = $after->value;
        }
        if ($search !== "") {
            $pattern = "%" . str_replace(["!", "%", "_"], ["!!", "!%", "!_"], mb_strtolower($search)) . "%";
            $where[] =
            "(LOWER(" .
            $code .
            ") LIKE ? ESCAPE '!' OR LOWER(" .
            $title .
            ") LIKE ? ESCAPE '!' OR LOWER(s." .
            $q("code") .
            ") LIKE ? ESCAPE '!' OR LOWER(pcs." . $q("code") .
            ") LIKE ? ESCAPE '!' OR LOWER(pcs." . $q("title") . ") LIKE ? ESCAPE '!')";
            $where[count($where) - 1] = '(' . $where[count($where) - 1] .
            ' OR LOWER(' . $courseNumber . ") LIKE ? ESCAPE '!')";
            array_push($params, $pattern, $pattern, $pattern, $pattern, $pattern, $pattern);
        }
        $rows = $this->sql->fetch(
            "SELECT s." .
                $q("id") .
                ", s." .
                $q("code") .
                " AS " .
                $q("section_code") .
                ", s." .
                $q("course_id") .
                ", d." .
                $q("mode") .
                " AS " .
                $q("delivery_mode") .
                ", s." .
                $q("term_id") .
                ", s." .
                $q("capacity") .
                ", s." .
                $q("web_registration") .
                ", s." .
                $q("fee_minor") .
                ", s." .
                $q("currency") .
                ", " .
                $code .
                " AS " .
                $q("course_code") .
                ", " .
                $title .
                " AS " .
                $q("title") .
                ", " .
                $credits .
                " AS " .
                $q("credits_milli") .
                ", " .
                $description .
                " AS " .
                $q("description") .
                ', offered.' . $q('continuing_education') . ' AS ' . $q('continuing_education') .
                ', offered.' . $q('auditing') . ' AS ' . $q('auditing') .
                ', offered.' . $q('student_selectable_credits') . ' AS ' . $q('student_selectable_credits') .
                ', offered_course.' . $q('credit_policy') . ' AS ' . $q('credit_policy') .
                ', ' . $courseNumber . ' AS ' . $q('course_number') .
                ', ' . $numberRecorded . ' AS ' . $q('course_number_recorded') .
                ", pcs." . $q("code") . " AS " . $q("subject_code") .
                ", pcs." . $q("title") . " AS " . $q("subject_title") .
                ", scb." .
                $q("course_version_id") .
                ", t." .
                $q("code") .
                " AS " .
                $q("term_code") .
                ", fp." . $q("given_name") . " AS " . $q("instructor_given_name") .
                ", fp." . $q("family_name") . " AS " . $q("instructor_family_name") .
                ", (SELECT COUNT(*) FROM " .
                $q("sis_enrollments") .
                " e WHERE e." .
                $q("section_id") .
                " = s." .
                $q("id") .
                " AND e." .
                $q("status") .
                " IN ('A', 'N')) AS " .
                $q("enrolled") .
                " FROM " .
                $q("sis_sections") .
                " s JOIN " .
                $q("sis_courses") .
                " c ON c." .
                $q("id") .
                " = s." .
                $q("course_id") .
                " JOIN " .
                $q("sis_terms") .
                " t ON t." .
                $q("id") .
                " = s." .
                $q("term_id") .
                " LEFT JOIN " .
                $q("sis_section_delivery") .
                " d ON d." .
                $q("section_id") .
                " = s." .
                $q("id") .
                // Team teaching: the catalog names the primary instructor only.
                " LEFT JOIN " . $q("sis_persons") . " fp ON fp." . $q("owner_user_id") . " = s." .
                $q("faculty_user_id") .
                " LEFT JOIN " .
                $q("sis_course_descriptions") .
                " x ON x." .
                $q("course_id") .
                " = c." .
                $q("id") .
                $course->joins("s") .
                ' LEFT JOIN ' . $q('sis_section_offering_versions') . ' choice ON choice.' . $q('id') .
                    ' = s.' . $q('id') .
                ' LEFT JOIN ' . $q('sis_section_versions') . ' offered ON offered.' . $q('id') .
                    ' = choice.' . $q('publication_id') .
                ' LEFT JOIN ' . $q('sis_course_versions') . ' offered_course ON offered_course.' . $q('id') .
                    ' = offered.' . $q('course_version_id') .
                " WHERE " .
                implode(" AND ", $where) .
                " ORDER BY s." .
                $q("id") .
                " DESC",
            $params,
            25,
        );
        foreach ($rows as &$row) {
            $row['auditing'] = \Domain\Registration\ValueObject\CourseAuditing::stored($row['auditing'])?->facts();
            if ((int) $row['student_selectable_credits'] === 1) {
                $row['student_selectable_credits'] = true;
                $row['credit_policy'] = \Domain\Catalog\ValueObject\CreditPolicy::stored(
                    $row['credit_policy']
                )?->describe();
                if ($row['credit_policy'] === null) {
                    throw new \Domain\Shared\EventSourcing\CorruptHistoryException();
                }
            } else {
                unset($row['student_selectable_credits'], $row['credit_policy']);
            }
            $row['continuing_education'] = \Domain\Catalog\ValueObject\ContinuingEducationUnits::stored(
                $row['continuing_education'],
            )?->describe();
            $instructor = trim(($row['instructor_given_name'] ?? '') . ' ' . ($row['instructor_family_name'] ?? ''));
            $row['instructor'] = $instructor === '' ? null : $instructor;
            unset($row['instructor_given_name'], $row['instructor_family_name']);
            $row["delivery_mode"] ??= "unspecified";
            $row["delivery_label"] = \Domain\Registration\Enum\DeliveryMode::parse(
                $row["delivery_mode"],
            )->label();
        }
        unset($row);
        $more = count($rows) === 25;
        $rows = array_slice($rows, 0, 24);
        return ["items" => $rows, "next_after" => $more ? $rows[23]["id"] : null];
    }

    public function news(?EntityId $owner, ?EntityId $after = null): array
    {
        $q = $this->sql->quote(...);
        $where = "p." . $q("status") . " = 'published' AND p." . $q("kind") . " = 'news'";
        $audience = new \Infrastructure\Persistence\SqlContentAudience($this->sql)->predicate($owner);
        $where .= ' AND ' . $audience['sql'];
        $visibility = \Infrastructure\Persistence\SqlPortalVisibility::window($this->sql, 'p', $this->clock->now());
        $where .= ' AND ' . $visibility['sql'];
        $params = [...$audience['parameters'], ...$visibility['parameters']];
        if ($after !== null) {
            $where .= " AND p." . $q("id") . " < ?";
            $params[] = $after->value;
        }
        $rows = $this->sql->fetch(
            "SELECT p." .
                $q("id") .
                ", p." .
                $q("code") .
                ", p." .
                $q("title") .
                ", p." .
                $q("content") .
                ", p." . $q('content_format') .
                ", a." .
                $q("published_at") .
                " FROM " .
                $q("sis_portal_posts") .
                " p LEFT JOIN " .
                $q("sis_portal_audiences") .
                " a ON a." .
                $q("post_id") .
                " = p." .
                $q("id") .
                " WHERE " .
                $where .
                " ORDER BY p." .
                $q("id") .
                " DESC",
            $params,
            24,
        );
        return array_map($this->newsContent(...), $rows);
    }

    public function article(string $code, ?EntityId $owner): array
    {
        $q = $this->sql->quote(...);
        $visibility = \Infrastructure\Persistence\SqlPortalVisibility::window($this->sql, 'p', $this->clock->now());
        $audience = new \Infrastructure\Persistence\SqlContentAudience($this->sql)->predicate($owner);
        $post = $this->sql->fetch(
            'SELECT p.* FROM ' . $q('sis_portal_posts') . ' p LEFT JOIN ' . $q('sis_portal_audiences')
            . ' a ON a.' . $q('post_id') . ' = p.' . $q('id') . ' WHERE p.' . $q('code')
            . " = ? AND p." . $q('status') . " = 'published' AND p." . $q('kind')
            . " = 'news' AND " . $visibility['sql'] . ' AND ' . $audience['sql'],
            [$code, ...$visibility['parameters'], ...$audience['parameters']],
            1,
        )[0] ?? throw new RecordNotFoundException('Article not found.');
        return $this->newsContent(array_intersect_key($post, array_flip([
            'id', 'title', 'content', 'code', 'content_format',
        ])));
    }

    private function newsContent(array $row): array
    {
        $row['content_html'] = $row['content_format'] === 'html' ? $this->markup->sanitize($row['content']) : null;
        $text = $row['content_html'] === null ? $row['content'] : $this->markup->plainText($row['content_html']);
        $row['excerpt'] = mb_strimwidth($text, 0, 180, '…');
        return $row;
    }

    public function audience(EntityId $post): string
    {
        return $this->sql->rows("sis_portal_audiences", ["post_id" => $post->value], 1)[0]["audience"] ??
        "campus";
    }

    public function setAudience(EntityId $post, string $audience): void
    {
        $this->sql->lock("sis_portal_posts", $post->value, "id");
        $existing = $this->sql->rows("sis_portal_audiences", ["post_id" => $post->value], 1);
        if ($existing === []) {
            $this->sql->insert("sis_portal_audiences", [
                "id" => EntityId::generate()->value,
                "post_id" => $post->value,
                "audience" => $audience,
                "published_at" => null,
            ]);
        } else {
            $this->sql->update(
                "sis_portal_audiences",
                ["audience" => $audience],
                ["post_id" => $post->value],
            );
        }
    }

    public function personForUser(EntityId $user): EntityId
    {
        $matches = $this->sql->rows('sis_persons', ['owner_user_id' => $user->value], 2);
        if (count($matches) > 1) {
            throw new AccessDeniedException();
        }
        return new EntityId($matches[0]['id'] ?? throw new RecordNotFoundException('Record not found.'));
    }

    public function lockTranscriptStudent(EntityId $student): void
    {
        $this->sql->lock('sis_students', $student->value, 'id');
    }

    public function lockPerson(EntityId $person): void
    {
        $this->sql->lock("sis_persons", $person->value, "id");
    }

    public function requireOwnedAccount(EntityId $user, EntityId $account): void
    {
        $record = $this->sql->one("sis_student_accounts", ["id" => $account->value]);
        $this->ownedStudent($user, new EntityId($record["student_id"]));
    }

    public function registrationStudents(EntityId $person): array
    {
        $students = [];
        foreach ($this->sql->rows('sis_students', ['person_id' => $person->value], 20) as $row) {
            $students[] = [
                'id' => $row['id'],
                'primary_program_id' => $row['primary_program_id'],
                ...$this->registeredSections(new EntityId($row['id'])),
            ];
        }
        return $students;
    }

    public function gradeContext(EntityId $user): array
    {
        $person = $this->personForUser($user);
        $filter = ['person_id' => $person->value];
        $students = [];
        foreach ($this->sql->rows('sis_students', $filter, 20) as $row) {
            $students[] = [
                'id' => $row['id'],
                'primary_program_id' => $row['primary_program_id'],
                'entry_term_id' => $row['entry_term_id'],
                'active' => $row['active'],
                ...$this->courseworkChoices(new EntityId($row['id'])),
            ];
        }
        return [
            'person_id' => $person->value,
            'students' => $students,
            'restrictions' => array_map(
                static fn(array $row): array => [
                    'code' => $row['code'],
                    'starts_on' => $row['starts_on'],
                    'ends_on' => $row['ends_on'],
                ],
                $this->sql->rows('sis_restrictions', $filter, 50),
            ),
        ];
    }

    public function courseworkChoices(EntityId $student, ?EntityId $after = null): array
    {
        $q = $this->sql->quote(...);
        $course = new \Infrastructure\Persistence\SectionCourseSql($this->sql);
        $parameters = [$student->value, 'A', 'N'];
        $boundary = '';
        if ($after !== null) {
            $anchor = $this->sql->rows('sis_enrollments', [
                'student_id' => $student->value,
                'id' => $after->value,
            ], 1);
            if (!in_array($anchor[0]['status'] ?? null, ['A', 'N'], true)) {
                throw new ConcurrentModificationException('Refresh coursework before continuing.');
            }
            $boundary = ' AND e.' . $q('id') . ' < ?';
            $parameters[] = $after->value;
        }
        $rows = $this->sql->fetch(
            'SELECT e.' . $q('id') . ', e.' . $q('section_id') . ', e.' . $q('status') .
            ', s.' . $q('code') . ' AS ' . $q('section_code') .
            ', ' . $course->value('code', 'c.' . $q('code')) . ' AS ' . $q('course_code') .
            ' FROM ' . $q('sis_enrollments') . ' e JOIN ' . $q('sis_sections') .
            ' s ON s.' . $q('id') . ' = e.' . $q('section_id') . ' AND s.' . $q('term_id') . ' = e.' . $q('term_id') .
            ' JOIN ' . $q('sis_courses') . ' c ON c.' . $q('id') . ' = s.' . $q('course_id') .
            $course->joins('s') .
            ' WHERE e.' . $q('student_id') . ' = ? AND e.' . $q('status') . ' IN (?, ?)' .
            $boundary . ' ORDER BY e.' . $q('id') . ' DESC',
            $parameters,
            101,
        );
        return [
            'enrollments' => array_slice($rows, 0, 100),
            'next_after' => count($rows) > 100 ? $rows[99]['id'] : null,
        ];
    }

    public function profileContext(EntityId $user): array
    {
        $person = $this->personForUser($user);
        return ['person' => $this->portalIdentity($person), 'students' => $this->studentLinks($person)];
    }

    public function transcriptContext(EntityId $user): array
    {
        $person = $this->personForUser($user);
        return [
            'person' => $this->portalIdentity($person),
            'students' => array_map(
                static fn(array $row): array => [
                    'id' => $row['id'],
                    'primary_program_id' => $row['primary_program_id'],
                ],
                $this->sql->rows('sis_students', ['person_id' => $person->value], 20),
            ),
        ];
    }

    private function portalIdentity(EntityId $person): array
    {
        $profile = $this->sql->one('sis_persons', ['id' => $person->value]);
        $identity = $this->sql->one('sis_person_identifiers', ['person_id' => $person->value]);
        return [
            'id' => $person->value,
            'given_name' => $profile['given_name'],
            'family_name' => $profile['family_name'],
            'institutional_id' => $identity['institutional_id'],
        ];
    }

    public function studentLinks(EntityId $person): array
    {
        return array_map(
            static fn(array $student): array => ['id' => $student['id']],
            $this->sql->rows('sis_students', ['person_id' => $person->value], 20),
        );
    }

    public function accountOverview(EntityId $user): array
    {
        $person = $this->personForUser($user);
        $students = $this->studentLinks($person);
        $accounts = [];
        foreach ($students as $student) {
            array_push($accounts, ...$this->sql->rows('sis_student_accounts', ['student_id' => $student['id']], 50));
        }
        return ['person_id' => $person->value, 'students' => $students, 'accounts' => $accounts];
    }

    public function applications(
        EntityId $user,
        ?EntityId $after = null,
        ?EntityId $application = null,
    ): array {
        $person = $this->personForUser($user);

        if (
            $after !== null
            && $this->sql->rows('sis_applications', ['id' => $after->value, 'person_id' => $person->value], 1) === []
        ) {
            throw new AccessDeniedException();
        }
        $rows = $this->applicationsForPerson($person, $after, $application);
        if ($application !== null && count($rows) !== 1) {
            throw new AccessDeniedException();
        }
        return [
            'person_id' => $person->value,
            'items' => array_slice($rows, 0, 50),
            'next_after' => count($rows) > 50 ? $rows[49]['id'] : null,
        ];
    }

    /** List only routing metadata; protected answers are loaded through their independently authorized read.
     * @return list<array<string, mixed>> */
    private function applicationsForPerson(
        EntityId $person,
        ?EntityId $after = null,
        ?EntityId $application = null,
    ): array {
        $q = $this->sql->quote(...);
        $reference = $application ?? $after;
        $filter = $reference === null ? '' : ' AND a.' . $q('id') . ($application === null ? ' < ?' : ' = ?');
        $columns = array_map(
            static fn (string $name): string => 'a.' . $q($name),
            ['id', 'person_id', 'program_id', 'entry_term_id', 'status', 'version'],
        );

        return $this->sql->fetch(
            'SELECT ' . implode(', ', $columns) . ', s.' . $q('id') . ' AS ' . $q('submission_id') .
            ', p.' . $q('code') . ' AS ' . $q('program_code') .
            ', p.' . $q('title') . ' AS ' . $q('program_title') .
            ', t.' . $q('code') . ' AS ' . $q('term_code') .
            ' FROM ' . $q('sis_applications') . ' a LEFT JOIN ' . $q('sis_form_submissions') .
            ' s ON s.' . $q('application_id') . ' = a.' . $q('id') .
            ' LEFT JOIN ' . $q('sis_programs') . ' p ON p.' . $q('id') . ' = a.' . $q('program_id') .
            ' LEFT JOIN ' . $q('sis_terms') . ' t ON t.' . $q('id') . ' = a.' . $q('entry_term_id') .
            ' WHERE a.' . $q('person_id') . ' = ?' .
            $filter . ' ORDER BY a.' . $q('id') . ' DESC',
            $reference === null ? [$person->value] : [$person->value, $reference->value],
            $application === null ? 51 : 2,
        );
    }

    public function ownedStudent(EntityId $user, EntityId $student): array
    {
        $record = $this->sql->one("sis_students", ["id" => $student->value]);
        if ($record["person_id"] !== $this->personForUser($user)->value) {
            throw new AccessDeniedException("Access denied.");
        }
        return $record;
    }

    public function ownedCourseworkSection(EntityId $user, EntityId $section): array
    {
        $q = $this->sql->quote(...);
        $course = new \Infrastructure\Persistence\SectionCourseSql($this->sql);
        $rows = $this->sql->fetch(
            'SELECT e.' . $q('id') . ' AS ' . $q('enrollment_id') . ', e.' . $q('student_id') .
            ', st.' . $q('person_id') . ', e.' . $q('status') . ', e.' . $q('version') .
            ', s.' . $q('code') . ' AS ' . $q('section_code') .
            ', ' . $course->value('code', 'c.' . $q('code')) . ' AS ' . $q('course_code') .
            ' FROM ' . $q('sis_enrollments') . ' e JOIN ' . $q('sis_students') .
            ' st ON st.' . $q('id') . ' = e.' . $q('student_id') .
            ' JOIN ' . $q('sis_persons') . ' p ON p.' . $q('id') . ' = st.' . $q('person_id') .
            ' JOIN ' . $q('sis_sections') . ' s ON s.' . $q('id') . ' = e.' . $q('section_id') .
            ' AND s.' . $q('term_id') . ' = e.' . $q('term_id') .
            ' JOIN ' . $q('sis_courses') . ' c ON c.' . $q('id') . ' = s.' . $q('course_id') .
            $course->joins('s') .
            ' WHERE p.' . $q('owner_user_id') . ' = ? AND e.' . $q('section_id') . ' = ? AND e.' .
            $q('status') . ' IN (?, ?) ORDER BY e.' . $q('id'),
            [$user->value, $section->value, 'A', 'N'],
            2,
        );
        if (count($rows) !== 1) {
            throw new AccessDeniedException();
        }
        return $rows[0];
    }

    public function registrationStudent(EntityId $person, EntityId $enrollment): ?EntityId
    {
        $q = $this->sql->quote(...);
        $rows = $this->sql->fetch(
            'SELECT e.' . $q('student_id') . ' FROM ' . $q('sis_enrollments') . ' e JOIN ' .
            $q('sis_students') . ' s ON s.' . $q('id') . ' = e.' . $q('student_id') .
            ' WHERE s.' . $q('person_id') . ' = ? AND e.' . $q('id') . ' = ?',
            [$person->value, $enrollment->value],
            1,
        );
        return $rows === [] ? null : new EntityId($rows[0]['student_id']);
    }

    public function registeredSections(
        EntityId $student,
        ?EntityId $after = null,
        ?EntityId $enrollment = null,
    ): array {
        if (
            $after !== null && $this->sql->rows('sis_enrollments', [
                'student_id' => $student->value,
                'id' => $after->value,
            ], 1) === []
        ) {
            throw new ConcurrentModificationException('Refresh the registered sections before continuing.');
        }
        $fields = array_flip([
            'id', 'section_id', 'section_code', 'course_code', 'status', 'basis', 'continuing_education', 'earned_ceus',
        ]);
        $rows = $this->enrollmentRows($student, $enrollment === null ? 101 : 1, $after, $enrollment);
        return [
            'enrollments' => array_map(
                static fn(array $item): array => array_intersect_key($item, $fields),
                array_slice($rows, 0, 100),
            ),
            'next_after' => count($rows) > 100 ? $rows[99]['id'] : null,
        ];
    }

    public function enrollments(EntityId $student): array
    {
        return $this->enrollmentRows($student, 100);
    }

    private function enrollmentRows(
        EntityId $student,
        int $limit,
        ?EntityId $after = null,
        ?EntityId $enrollment = null,
    ): array {
        $q = $this->sql->quote(...);
        $reference = $enrollment ?? $after;
        $filter = $reference === null ? '' : ' AND e.' . $q('id') . ($enrollment === null ? ' < ?' : ' = ?');
        $course = new \Infrastructure\Persistence\SectionCourseSql($this->sql);
        $rows = $this->sql->fetch(
            "SELECT e." .
                $q("id") .
                ", e." . $q("basis") .
                ", e." .
                $q("section_id") .
                ", e." .
                $q("status") .
                ", e." .
                $q("term_id") .
                ", s." .
                $q("code") .
                " AS " .
                $q("section_code") .
                ", " .
                $course->value("code", "c." . $q("code")) .
                " AS " .
                $q("course_code") .
                ", " .
                $course->value("title", "c." . $q("title")) .
                " AS " .
                $q("title") .
                ", " .
                'COALESCE(ev.' . $q('selected_credits_milli') . ', accepted.' . $q('credits_milli') . ', ' .
                    $course->value("credits_milli", "c." . $q("credits_milli")) . ')' .
                " AS " .
                $q("credits_milli") .
                ', ceu.' . $q('earned_ceus') . ' AS ' . $q('earned_ceus') .
                ', accepted.' . $q('continuing_education') . ' AS ' . $q('continuing_education') .
                ", scb." .
                $q("course_version_id") .
                " FROM " .
                $q("sis_enrollments") .
                " e JOIN " .
                $q("sis_sections") .
                " s ON s." .
                $q("id") .
                " = e." .
                $q("section_id") .
                " JOIN " .
                $q("sis_courses") .
                " c ON c." .
                $q("id") .
                " = s." .
                $q("course_id") .
                $course->joins("s") .
                ' LEFT JOIN ' . $q('sis_enrollment_section_versions') . ' ev ON ev.' . $q('id') . ' = e.' . $q('id') .
                ' LEFT JOIN ' . $q('sis_section_versions') . ' accepted ON accepted.' . $q('id') .
                    ' = ev.' . $q('publication_id') .
                ' LEFT JOIN ' . $q('sis_academic_credit_streams') . ' ceu ON ceu.' . $q('enrollment_id') .
                    ' = e.' . $q('id') .
                " WHERE e." .
                $q("student_id") .
                " = ?" . $filter . " ORDER BY e." .
                $q("id") .
                " DESC",
            $reference === null ? [$student->value] : [$student->value, $reference->value],
            $limit,
        );
        foreach ($rows as &$row) {
            if ($row['basis'] === 'audit') {
                $row['credits_milli'] = 0;
                $row['continuing_education'] = null;
            }
            $award = \Domain\AcademicRecord\ValueObject\EarnedCeus::stored($row['earned_ceus']);
            $row['earned_ceus'] = $award === null ? null : array_intersect_key(
                $award->facts,
                array_flip(['earned_milli', 'completed_on'])
            );
            $row['continuing_education'] = \Domain\Catalog\ValueObject\ContinuingEducationUnits::stored(
                $row['continuing_education'],
            )?->describe();
        }
        unset($row);
        return $rows;
    }

    public function addTranscriptRequest(EntityId $id, array $data): void
    {
        $this->sql->insert("sis_transcript_requests", ["id" => $id->value] + $data);
    }

    public function transcriptRequests(
        ?EntityId $owner,
        ?EntityId $after = null,
        int $limit = 50,
    ): array {
        $q = $this->sql->quote(...);
        $where = [];
        $params = [];
        if ($owner !== null) {
            $where[] = $q("owner_user_id") . " = ?";
            $params[] = $owner->value;
            $where[] = (
                $q('student_id') . ' IN (SELECT s.' . $q('id') . ' FROM ' . $q('sis_students')
                . ' s JOIN ' . $q('sis_persons') . ' p ON p.' . $q('id') . ' = s.' . $q('person_id')
                . ' WHERE p.' . $q('owner_user_id') . ' = ?)'
            );
            $params[] = $owner->value;
        }
        if ($owner !== null && $after !== null) {
            $boundary = $this->sql->fetch(
                'SELECT ' . $q('id') . ' FROM ' . $q('sis_transcript_requests')
                . ' WHERE ' . implode(' AND ', $where) . ' AND ' . $q('id') . ' = ?',
                [...$params, $after->value],
                1,
            );
            if ($boundary === []) {
                throw new AccessDeniedException();
            }
        }
        if ($after !== null) {
            $where[] = $q("id") . " < ?";
            $params[] = $after->value;
        }
        return $this->sql->fetch(
            "SELECT " .
                $q("id") .
                ", " .
                $q("student_id") .
                ", " .
                $q("delivery") .
                ", " .
                $q("status") .
                ", " .
                $q("requested_at") .
                ", " .
                $q("version") .
                " FROM " .
                $q("sis_transcript_requests") .
                ($where === [] ? "" : " WHERE " . implode(" AND ", $where)) .
                " ORDER BY " .
                $q("id") .
                " DESC",
            $params,
            min(51, max(1, $limit)),
        );
    }

    public function transcriptRequest(EntityId $id): array
    {
        return $this->sql->one("sis_transcript_requests", ["id" => $id->value]);
    }

    public function changeTranscriptStatus(EntityId $id, string $status, int $version): void
    {
        if (
            $this->sql->update(
                "sis_transcript_requests",
                ["status" => $status, "version" => $version + 1],
                ["id" => $id->value, "version" => $version],
            ) !== 1
        ) {
            throw new ConcurrentModificationException("The transcript request changed.");
        }
    }
}
