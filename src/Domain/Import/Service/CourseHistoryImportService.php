<?php

declare(strict_types=1);

namespace Domain\Import\Service;

use Domain\AcademicRecord\ValueObject\GradeSnapshot;
use Domain\Audit\Repository\AuditTrail;
use Domain\Communications\Service\MessageCipher;
use Domain\Gradebook\Service\AcademicGradeCatalog;
use Domain\Import\Event\CourseHistoryWasImported;
use Domain\Import\Event\ImportedCourseHistoryWasCorrected;
use Domain\Import\ImportedCourseHistoryRecord;
use Domain\Import\Repository\CourseHistoryImportRepository;
use Domain\Import\ValueObject\CourseHistoryImportRow;
use Domain\Import\ValueObject\ImportedCourseHistoryRecordId;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\DerivedIdentity;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;
use Throwable;

use function Codefy\Framework\Helpers\trans;

/**
 * Reviewed import of past course grades ("course_history") and transfer credit ("transfer_history") for verified
 * students. "Add new records" creates imported rows awaiting verification; "Update records from this source" changes
 * only unverified rows this source imported before. With "verify as imported", the confirming staff member verifies
 * every row that passed all checks while the import is applied; rows held for a possible problem stay unverified.
 * Imported grades are never registrations: no seats, charges, Moodle enrollments, waitlists or census rows.
 */
final readonly class CourseHistoryImportService
{
    public const string COURSES = 'course_history';
    public const string TRANSFERS = 'transfer_history';
    public const array TARGETS = [self::COURSES => 'course', self::TRANSFERS => 'transfer'];
    public const array MODES = ['add', 'update'];
    /** Processing batch: each batch is one transaction. */
    public const int BATCH = 25;

    public function __construct(
        private CourseHistoryCsvMapper $mapper,
        private CourseHistoryImportRepository $imports,
        private ImportedCourseHistoryLedger $ledger,
        private ImportedCourseHistoryReview $review,
        private AcademicGradeCatalog $grades,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private MessageCipher $cipher,
        private Clock $clock,
    ) {
    }

    public function forAccess(StudentAccess $access): self
    {
        return new self(
            $this->mapper,
            $this->imports,
            $this->ledger,
            $this->review->forAccess($access),
            $this->grades,
            $access,
            $this->transactions,
            $this->audit,
            $this->cipher,
            $this->clock,
        );
    }

    /**
     * @param array<string,mixed> $request target, source, csv, mapping, delimiter, reason, mode, verify, choices
     * @return array<string,mixed>
     */
    public function preview(#[\SensitiveParameter] array $request, bool $batch = false): array
    {
        $request = self::request($request);
        $actor = $this->actor($request);
        $kind = self::TARGETS[$request['target']];
        $fields = CourseHistoryImportRow::FIELDS[$kind];
        $prepared = $this->mapper->prepare(
            $request['csv'],
            $request['mapping'],
            $request['delimiter'],
            $fields['required'],
            $fields['optional'],
        );
        if ($request['mapping'] === []) {
            $this->actor($request, $actor);
            return ['headers' => $prepared['headers'], 'plan' => [], 'summary' => self::counts([]),
                'ready' => false, 'review_token' => null, 'mode' => $request['mode'], 'verify' => $request['verify'],
                'fields' => $fields];
        }
        $plan = $this->plan($prepared['rows'], $request);
        $summary = self::counts($plan);
        $ready = $summary['conflict'] === 0 && $summary['invalid'] === 0 &&
        ($batch || $summary['create'] + $summary['update'] > 0);
        $token = null;
        if ($ready) {
            $this->reason($request['reason']);
            $token = $this->cipher->seal(json_encode([
                'purpose' => 'course-history-import',
                'actor_id' => $actor->value,
                'operation_id' => EntityId::generate()->value,
                'request_hash' => self::hash(self::reviewed($request)),
                'plan_hash' => self::hash($plan),
                'expires_at' => $this->clock->now()->getTimestamp() + 1200,
            ], JSON_THROW_ON_ERROR));
        }
        $this->actor($request, $actor);
        return ['headers' => $prepared['headers'], 'plan' => $plan, 'summary' => $summary, 'ready' => $ready,
            'review_token' => $token, 'mode' => $request['mode'], 'verify' => $request['verify'],
            'review_minutes' => 20, 'fields' => $fields];
    }

    /**
     * Applies one reviewed batch. The plan is recomputed under the same rules and must equal the reviewed plan.
     * @param array<string,mixed> $request
     * @return array{imported:int,linked:int,skipped:int,omitted:int}
     */
    public function commit(#[\SensitiveParameter] array $request, #[\SensitiveParameter] string $token): array
    {
        $request = self::request($request);
        $actor = $this->actor($request);
        $reason = $this->reason($request['reason']);
        $ticket = $this->ticket($token, $actor, self::hash(self::reviewed($request)));
        $operation = new EntityId($ticket['operation_id']);
        $job = new EntityId($request['job_id'] ?? throw new InvalidArgumentException(
            trans('Queue the import before processing it.'),
        ));
        $kind = self::TARGETS[$request['target']];
        $fields = CourseHistoryImportRow::FIELDS[$kind];
        $rows = $this->mapper->prepare(
            $request['csv'],
            $request['mapping'],
            $request['delimiter'],
            $fields['required'],
            $fields['optional'],
        )['rows'];
        if (count($rows) > self::BATCH) {
            throw new InvalidArgumentException(trans('Process at most 25 rows per batch.'));
        }
        $apply = function () use ($request, $reason, $ticket, $operation, $job, $rows, $actor): array {
            $this->actor($request, $actor);
            if ($this->clock->now()->getTimestamp() >= $ticket['expires_at']) {
                throw new ConcurrentModificationException(trans('The import review expired. Review it again.'));
            }
            $plan = $this->plan($rows, $request);
            if (!hash_equals($ticket['plan_hash'], self::hash($plan))) {
                throw new ConcurrentModificationException(trans(
                    'Students, terms, courses or source records changed after review. Review the import again.',
                ));
            }
            $counts = ['imported' => 0, 'linked' => 0, 'skipped' => 0, 'omitted' => 0];
            $verify = [];
            foreach ($plan as $item) {
                if ($item['action'] === 'create') {
                    $id = $this->import($item, $request, $operation, $job, $actor, $reason);
                    if ($request['verify'] && !$item['hold']) {
                        $verify[] = $id;
                    }
                } elseif ($item['action'] === 'update') {
                    $this->correct($item, $operation, $actor, $reason);
                }
                $counts[match ($item['action']) {
                    'create' => 'imported',
                    'update' => 'linked',
                    'skip' => 'skipped',
                    default => 'omitted',
                }]++;
            }
            if ($verify !== []) {
                $this->review->verifyWithinImport($verify, $actor, $reason);
            }
            $this->audit->record($actor, 'course_history_import.batch_completed', $operation);
            $this->actor($request, $actor);
            return $counts;
        };
        return $this->transactions->run($apply);
    }

    /** @param array<string,mixed> $item */
    private function import(
        array $item,
        array $request,
        EntityId $operation,
        EntityId $job,
        EntityId $actor,
        #[\SensitiveParameter] string $reason,
    ): EntityId {
        $record = DerivedIdentity::from($operation, 'course-history.record.' . $item['row']);
        $facts = $item['facts'];
        $root = ImportedCourseHistoryRecord::root(new ImportedCourseHistoryRecordId($record->value));
        $this->ledger->append($root, CourseHistoryWasImported::class, [
            'decision_id' => $record->value,
            'source' => $request['source'],
            // The other system's own identifier; not an etsis identifier.
            'source_record' => $item['external_id'],
            'job_id' => $job->value,
            'facts' => $facts,
        ], $record, $actor, $reason);
        $now = $this->clock->now()->getTimestamp();
        $this->imports->insert([
            'id' => $record->value,
            'source' => $request['source'],
            'external_id' => $item['external_id'],
            'external_key' => mb_strtolower($item['external_id']),
            'job_id' => $job->value,
            'state' => 'unverified',
            'version' => 1,
            'content_hash' => self::hash($item['values']),
            'imported_by' => $actor->value,
            'imported_at' => $now,
            'updated_at' => $now,
            'decided_by' => null,
            'decided_at' => null,
            'credit_id' => null,
        ] + $facts);
        $this->audit->record($actor, 'course_history_import.record_imported', $record);
        return $record;
    }

    /** @param array<string,mixed> $item */
    private function correct(
        array $item,
        EntityId $operation,
        EntityId $actor,
        #[\SensitiveParameter] string $reason,
    ): void {
        $id = new EntityId($item['record_id']);
        $current = $this->imports->lock($id) ?? throw new ConcurrentModificationException();
        if ($current['state'] !== 'unverified' || (int) $current['version'] !== $item['version']) {
            throw new ConcurrentModificationException(trans('The imported record changed. Review it again.'));
        }
        $root = $this->ledger->load($id);
        if ($root->playhead() !== $item['version'] || $root->currentFacts() !== $item['before']) {
            throw new ConcurrentModificationException(trans('The imported record changed. Review it again.'));
        }
        $decision = DerivedIdentity::from($operation, 'course-history.correct.' . $id->value);
        $this->ledger->append($root, ImportedCourseHistoryWasCorrected::class, [
            'decision_id' => $decision->value,
            'previous_decision_id' => $root->decision(),
            'before' => $item['before'],
            'after' => $item['facts'],
        ], $decision, $actor, $reason);
        $this->imports->update($id, $item['version'], $item['facts'] + [
            'version' => $item['version'] + 1,
            'content_hash' => self::hash($item['values']),
            'updated_at' => $this->clock->now()->getTimestamp(),
        ]);
        $this->audit->record($actor, 'course_history_import.record_updated', $id);
    }

    /**
     * @param list<array<string,mixed>> $rows
     * @param array<string,mixed> $request
     * @return list<array<string,mixed>>
     */
    private function plan(array $rows, array $request): array
    {
        $kind = self::TARGETS[$request['target']];
        $parsed = [];
        foreach ($rows as $input) {
            try {
                $parsed[] = CourseHistoryImportRow::from($kind, $input);
            } catch (InvalidArgumentException $error) {
                $parsed[] = ['row' => $input['row'], 'message' => $error->getMessage(),
                    'external_id' => mb_substr(trim((string) ($input['external_id'] ?? '')), 0, 80)];
            }
        }
        $valid = array_values(array_filter($parsed, static fn($r): bool => $r instanceof CourseHistoryImportRow));
        $choices = $request['choices'];
        $kept = array_values(array_filter(
            $valid,
            static fn(CourseHistoryImportRow $r): bool => ($choices[$r->externalId] ?? null) !== 'skip',
        ));
        $terms = $this->imports->terms(array_map(static fn($r) => $r->termCode, $valid));
        $courses = $this->imports->courses(array_map(static fn($r) => $r->courseCode, $valid));
        $institutions = $this->imports->institutions(array_values(array_filter(
            array_map(static fn($r) => $r->institutionCode, $valid),
        )));
        $imported = $this->imports->importedStudents($request['source'], array_values(array_filter(array_map(
            static fn($r) => $r->studentSourceId === null ? null : mb_strtolower($r->studentSourceId),
            $valid,
        ))));
        $byId = $this->imports->studentsByInstitutionalId(array_values(array_filter(
            array_map(static fn($r) => $r->institutionalId, $valid),
        )));
        $existing = $this->imports->bySource(
            $kind,
            $request['source'],
            array_map(static fn($r) => mb_strtolower($r->externalId), $valid),
        );
        $externalCount = [];
        foreach ($kept as $row) {
            $key = mb_strtolower($row->externalId);
            $externalCount[$key] = ($externalCount[$key] ?? 0) + 1;
        }
        // First pass: who each row names, so duplicates of one attempt can be held for review.
        $students = [];
        foreach ($valid as $row) {
            $students[$row->row] = $this->student($row, $imported, $byId);
        }
        $known = array_values(array_unique(array_filter(array_map(
            static fn(array $s): ?string => $s['student_id'] ?? null,
            $students,
        ))));
        $attempts = $request['mode'] === 'add' ? $this->imports->attempts($known) : [];
        $inFile = [];
        foreach ($kept as $row) {
            $student = $students[$row->row]['student_id'] ?? null;
            $course = $courses[$row->courseCode] ?? [];
            $term = $terms[$row->termCode] ?? null;
            if ($student !== null && count($course) === 1 && $term !== null) {
                $key = $student . '|' . $course[0]['id'] . '|' . $term['id'];
                $inFile[$key] = ($inFile[$key] ?? 0) + 1;
            }
        }
        $today = $this->clock->now()->format('Y-m-d');
        $plan = [];
        foreach ($parsed as $row) {
            if (!$row instanceof CourseHistoryImportRow) {
                $omit = $row['external_id'] !== '' && ($choices[$row['external_id']] ?? null) === 'skip';
                $plan[] = ['row' => $row['row'], 'external_id' => $row['external_id'],
                    'action' => $omit ? 'omitted' : 'invalid',
                    'message' => $omit ? trans('Left out of this import.') : $row['message']];
                continue;
            }
            $item = ['row' => $row->row, 'external_id' => $row->externalId,
                'values' => array_diff_key($row->values(), ['row' => true])];
            if (($choices[$row->externalId] ?? null) === 'skip') {
                $plan[] = $item + ['action' => 'omitted', 'message' => trans('Left out of this import.')];
                continue;
            }
            $plan[] = $item + $this->decide($row, $kind, $request, [
                'student' => $students[$row->row],
                'term' => $terms[$row->termCode] ?? null,
                'course' => $courses[$row->courseCode] ?? [],
                'institution' => $row->institutionCode === null ? null : ($institutions[$row->institutionCode] ?? []),
                'existing' => $existing[mb_strtolower($row->externalId)] ?? [],
                'duplicate_source' => ($externalCount[mb_strtolower($row->externalId)] ?? 0) > 1,
                'attempts' => $attempts,
                'in_file' => $inFile,
                'today' => $today,
            ]);
        }
        return $plan;
    }

    /**
     * @param array<string,list<array<string,mixed>>> $imported
     * @param array<string,array<string,mixed>> $byId
     * @return array<string,mixed>
     */
    private function student(CourseHistoryImportRow $row, array $imported, array $byId): array
    {
        if ($row->studentSourceId !== null) {
            $found = $imported[mb_strtolower($row->studentSourceId)] ?? [];
            if ($found === []) {
                return ['problem' => trans(
                    'This source has not imported this student. Import students from the same source first.',
                )];
            }
            if (count($found) > 1 || $found[0]['external_id'] !== $row->studentSourceId) {
                return ['problem' => trans('The student source ID differs in letter case. Correct the source file.')];
            }
            if ($found[0]['state'] !== 'verified') {
                return ['problem' => $found[0]['state'] === 'unverified'
                    ? trans('Verify the imported student first.')
                    : trans('The imported student was rejected.')];
            }
            return ['student_id' => $found[0]['student_id'], 'assignment_id' => $found[0]['assignment_id']];
        }
        $found = $byId[$row->institutionalId] ?? null;
        if ($found === null) {
            return ['problem' => trans('No student has this institutional ID.')];
        }
        $assignments = $found['assignments'];
        if ($row->programCode !== null) {
            $assignments = array_values(array_filter(
                $assignments,
                static fn(array $a): bool => strtoupper($a['code']) === $row->programCode,
            ));
        }
        if (count($assignments) !== 1) {
            return ['problem' => $assignments === []
                ? trans('The student has no program with this code.')
                : trans('The student has several programs. Add a program code column.')];
        }
        return ['student_id' => $found['student_id'], 'assignment_id' => $assignments[0]['id']];
    }

    /** @param array<string,mixed> $context @return array<string,mixed> */
    private function decide(CourseHistoryImportRow $row, string $kind, array $request, array $context): array
    {
        $conflict = static fn(string $message): array => ['action' => 'conflict', 'message' => $message];
        if ($context['duplicate_source']) {
            return $conflict(trans(
                'Another row uses this source ID, perhaps in different letter case. Leave one out.',
            ));
        }
        $student = $context['student'];
        if (isset($student['problem'])) {
            return $conflict($student['problem']);
        }
        $term = $context['term'];
        if ($term === null) {
            return $conflict(trans('No term uses this term code.'));
        }
        if ($term['ends_on'] >= $context['today']) {
            return $conflict(trans(
                'This term has not ended. Current and future coursework goes through registration.',
            ));
        }
        if (count($context['course']) !== 1) {
            return $conflict($context['course'] === []
                ? trans('No course uses this code. Import or create the course first.')
                : trans('Several courses use this code.'));
        }
        $course = $context['course'][0];
        if ($context['institution'] === []) {
            return $conflict(trans('No external institution uses this code. Leave the code out or add it first.'));
        }
        try {
            $grade = GradeSnapshot::fromRow($this->grades->byCode(
                $row->grade,
                new EntityId($student['student_id']),
                assignment: new EntityId($student['assignment_id']),
            ));
        } catch (Throwable) {
            return $conflict(trans('This grade is not in the student\'s grading scale. No grade is guessed.'));
        }
        if ($kind === 'transfer' && !$grade->facts['passes']) {
            return $conflict(trans('Transfer credit needs a passing grade.'));
        }
        $institution = $context['institution'][0] ?? null;
        $facts = [
            'kind' => $kind,
            'student_id' => $student['student_id'],
            'assignment_id' => $student['assignment_id'],
            'term_id' => $term['id'],
            'course_id' => $course['id'],
            'attempted_milli' => $row->creditsMilli,
            'grade_code' => $row->grade,
            'institution_name' => $kind === 'transfer' ? ($institution['name'] ?? $row->institutionName) : null,
            'institution_code' => $kind === 'transfer' ? ($institution['code'] ?? null) : null,
            'institution_id' => $kind === 'transfer' ? ($institution['id'] ?? null) : null,
            'external_course_code' => $kind === 'transfer' ? $row->externalCourseCode : null,
            'external_course_title' => $kind === 'transfer' ? $row->externalCourseTitle : null,
            'recorded_grade' => $kind === 'transfer' ? $row->recordedGrade : null,
            'completed_on' => $kind === 'transfer' ? ($row->completedOn ?? $term['ends_on']) : null,
        ];
        if ($kind === 'transfer' && $facts['completed_on'] > $context['today']) {
            return $conflict(trans('A completion date cannot be in the future.'));
        }
        $earned = $grade->quantities($row->creditsMilli, 'A')['completed_milli'];
        $hold = null;
        if ($kind === 'course' && $row->earnedMilli !== null && $row->earnedMilli !== $earned) {
            $hold = trans('The source\'s earned credits differ from this grade\'s rules. Review before verifying.');
        }
        $attemptKey = $student['student_id'] . '|' . $course['id'] . '|' . $term['id'];
        // A file naming one attempt twice is corrected before import, so every server batch sees the same plan.
        if ($kind === 'course' && ($context['in_file'][$attemptKey] ?? 0) > 1) {
            return $conflict(trans(
                'Another row has this student, course and term. Leave one out or correct the term.',
            ));
        }
        if ($kind === 'course' && ($context['attempts'][$attemptKey] ?? 0) > 0) {
            $hold = trans('The student already has this course in this term. It may be a duplicate. Review it.');
        }
        $existing = $context['existing'];
        if ($request['mode'] === 'update') {
            if ($existing === []) {
                return ['action' => 'omitted', 'message' => trans(
                    'This source has not imported this row before. Update mode never creates records.',
                )];
            }
            $record = $existing[0];
            if (count($existing) > 1 || $record['external_id'] !== $row->externalId) {
                return $conflict(trans('The recorded source ID differs in letter case. Correct the source file.'));
            }
            if ($record['state'] === 'verified') {
                return $conflict(trans('This row is verified. Correct it from the student\'s academic record.'));
            }
            if ($record['state'] !== 'unverified') {
                return $conflict(trans('This imported row was rejected. It cannot be updated.'));
            }
            $before = ImportedCourseHistoryReview::facts($record);
            if ($before['student_id'] !== $facts['student_id']) {
                return $conflict(trans('Student changes are not imported. Reject this row and import it again.'));
            }
            if ($before === $facts) {
                return ['action' => 'skip', 'record_id' => $record['id'], 'message' => trans('No changes.')];
            }
            return ['action' => 'update', 'record_id' => $record['id'], 'version' => (int) $record['version'],
                'before' => $before, 'facts' => $facts, 'message' => trans('Update this unverified imported row.')];
        }
        if ($existing !== []) {
            return $conflict(trans(
                'This source already imported this row. Choose Update records from this source to change it.',
            ));
        }
        return ['action' => 'create', 'facts' => $facts, 'hold' => $hold !== null,
            'earned_milli' => $earned, 'counts_gpa' => $grade->facts['counts_gpa'],
            'message' => $hold ?? ($request['verify']
                ? trans('Import and verify.')
                : trans('Import as unverified.'))];
    }

    /** @return array<string,int> */
    private static function counts(array $plan): array
    {
        $counts = array_fill_keys(['create', 'update', 'skip', 'omitted', 'conflict', 'invalid', 'hold'], 0);
        foreach ($plan as $item) {
            $counts[$item['action']]++;
            if (!empty($item['hold'])) {
                $counts['hold']++;
            }
        }
        return $counts;
    }

    /**
     * @param array<string,mixed> $request
     * @return array<string,mixed>
     */
    public static function request(#[\SensitiveParameter] array $request): array
    {
        $source = $request['source'] ?? null;
        $mode = $request['mode'] ?? 'add';
        $choices = $request['choices'] ?? [];
        $target = $request['target'] ?? null;
        if (
            !is_string($target) || !isset(self::TARGETS[$target]) ||
            !is_string($source) || preg_match('/^[A-Za-z0-9._-]{1,80}$/D', $source) !== 1 ||
            !is_string($request['csv'] ?? null) || !is_array($request['mapping'] ?? null) ||
            !is_string($request['delimiter'] ?? ',') || !is_string($request['reason'] ?? '') ||
            !in_array($mode, self::MODES, true) || !is_array($choices) || !array_is_list($choices) ||
            count($choices) > 5000 || !is_bool($request['verify'] ?? false) ||
            (isset($request['job_id']) && !is_string($request['job_id']))
        ) {
            throw new InvalidArgumentException(trans(
                'Choose a destination, a source name of up to 80 letters, numbers, dots or hyphens, a CSV and a mode.',
            ));
        }
        $selected = [];
        foreach ($choices as $choice) {
            if (
                !is_array($choice) || !is_string($choice['external_id'] ?? null) ||
                ($choice['action'] ?? null) !== 'skip' || isset($selected[$choice['external_id']])
            ) {
                throw new InvalidArgumentException(trans('A row choice is invalid.'));
            }
            $selected[$choice['external_id']] = 'skip';
        }
        ksort($selected, SORT_STRING);
        if (isset($request['job_id'])) {
            new EntityId($request['job_id']);
        }
        return [
            'target' => $target,
            'source' => strtolower($source),
            'csv' => $request['csv'],
            'mapping' => $request['mapping'],
            'delimiter' => $request['delimiter'] ?? ',',
            'reason' => $request['reason'] ?? '',
            'mode' => $mode,
            // Verifying while importing applies to new rows only; update mode never verifies.
            'verify' => $mode === 'add' && ($request['verify'] ?? false),
            'choices' => $selected,
        ] + (isset($request['job_id']) ? ['job_id' => $request['job_id']] : []);
    }

    /** The reviewed request without the file bytes, so batches can be checked against their own slice. */
    private static function reviewed(array $request): array
    {
        return [$request['target'], $request['source'], $request['mapping'], $request['delimiter'],
            $request['mode'], $request['verify'], hash('sha256', $request['reason']), $request['choices']];
    }

    private static function hash(mixed $value): string
    {
        return hash('sha256', json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    /** @return array<string,mixed> */
    private function ticket(#[\SensitiveParameter] string $token, EntityId $actor, string $request): array
    {
        try {
            if ($token === '' || strlen($token) > 100000) {
                throw new InvalidArgumentException();
            }
            $ticket = json_decode($this->cipher->open($token), true, 4, JSON_THROW_ON_ERROR);
            if (
                !is_array($ticket) || count($ticket) !== 6 ||
                ($ticket['purpose'] ?? null) !== 'course-history-import' ||
                ($ticket['actor_id'] ?? null) !== $actor->value || ($ticket['request_hash'] ?? null) !== $request ||
                !is_string($ticket['plan_hash'] ?? null) || !is_int($ticket['expires_at'] ?? null) ||
                !is_string($ticket['operation_id'] ?? null)
            ) {
                throw new InvalidArgumentException();
            }
            new EntityId($ticket['operation_id']);
            return $ticket;
        } catch (Throwable) {
            throw new ValidationException([
                ['field' => 'review_token', 'message' => trans('Review the import again.')],
            ]);
        }
    }

    private function reason(#[\SensitiveParameter] string $value): string
    {
        $value = trim($value);
        if (
            $value === '' || mb_strlen($value) > 500 || !mb_check_encoding($value, 'UTF-8') ||
            preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value) === 1
        ) {
            throw new InvalidArgumentException(trans('Provide an import reason up to 500 characters.'));
        }
        return $value;
    }

    /** Importing needs the import duty and student read; verifying while importing also needs the verify duties. */
    private function actor(array $request, ?EntityId $expected = null): EntityId
    {
        $actor = $this->access->requirePermission('sis:import:manage');
        $duties = self::duties($request['target'], $request['verify']);
        foreach ($duties as $duty) {
            if ($this->access->requirePermission($duty)->value !== $actor->value) {
                throw new AccessDeniedException(trans('The import authority changed.'));
            }
        }
        if ($expected !== null && $expected->value !== $actor->value) {
            throw new AccessDeniedException(trans('The import authority changed.'));
        }
        return $actor;
    }

    /** @return list<string> */
    public static function duties(string $target, bool $verify): array
    {
        return ['sis:student:read', ...($verify ? ['sis:gradebook:amend'] : []),
            ...($verify && $target === self::TRANSFERS ? ['sis:transfer:manage'] : [])];
    }
}
