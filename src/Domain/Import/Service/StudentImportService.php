<?php

declare(strict_types=1);

namespace Domain\Import\Service;

use Domain\Audit\Repository\AuditTrail;
use Domain\Communications\Service\MessageCipher;
use Domain\Import\Event\ImportedStudentRecordWasCorrected;
use Domain\Import\Event\StudentRecordWasImported;
use Domain\Import\ImportedStudentRecord;
use Domain\Import\Repository\StudentImportRepository;
use Domain\Import\ValueObject\StudentImportRow;
use Domain\Person\Service\PersonProfileEditor;
use Domain\Person\Service\PersonRegistrationService;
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
 * Reviewed student import from another system. "Add new records" creates imported records awaiting verification
 * (and a new person through ordinary people intake, unless staff explicitly link an existing person); "Update records
 * from this source" changes only records this source imported before and that staff have not verified yet.
 * Nothing here creates a student: verification is a separate staff decision.
 */
final readonly class StudentImportService
{
    public const string TARGET = 'students';
    public const array MODES = ['add', 'update'];
    /** Processing batch: each batch is one transaction. */
    public const int BATCH = 10;

    public function __construct(
        private StudentCsvMapper $mapper,
        private StudentImportRepository $imports,
        private PersonRegistrationService $people,
        private PersonProfileEditor $profiles,
        private ImportedStudentLedger $ledger,
        private ImportedStudentReview $review,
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
            $this->people->forAccess($access),
            $this->profiles->forAccess($access),
            $this->ledger,
            $this->review->forAccess($access),
            $access,
            $this->transactions,
            $this->audit,
            $this->cipher,
            $this->clock,
        );
    }

    /**
     * @param array<string,mixed> $request source, csv, mapping, delimiter, reason, mode and choices
     * @return array<string,mixed>
     */
    public function preview(#[\SensitiveParameter] array $request, bool $batch = false): array
    {
        $actor = $this->actor();
        $request = self::request($request);
        $prepared = $this->mapper->prepare($request['csv'], $request['mapping'], $request['delimiter']);
        if ($request['mapping'] === []) {
            $this->actor($actor);
            return ['headers' => $prepared['headers'], 'plan' => [], 'summary' => self::counts([]),
                'ready' => false, 'review_token' => null, 'mode' => $request['mode']];
        }
        $plan = $this->plan($prepared['rows'], $request);
        $summary = self::counts($plan);
        // A processing batch may hold only rows left out or unchanged; the whole review must change something.
        $ready = $summary['conflict'] === 0 && $summary['invalid'] === 0 &&
        ($batch || $summary['create'] + $summary['link'] + $summary['update'] > 0);
        $token = null;
        if ($ready) {
            $this->reason($request['reason']);
            $now = $this->clock->now()->getTimestamp();
            $token = $this->cipher->seal(json_encode([
                'purpose' => 'student-import',
                'actor_id' => $actor->value,
                'operation_id' => EntityId::generate()->value,
                'request_hash' => self::hash(self::reviewed($request)),
                'plan_hash' => self::hash($plan),
                'expires_at' => $now + 1200,
            ], JSON_THROW_ON_ERROR));
        }
        $this->actor($actor);
        return ['headers' => $prepared['headers'], 'plan' => $plan, 'summary' => $summary, 'ready' => $ready,
            'review_token' => $token, 'mode' => $request['mode'], 'verify' => $request['verify'],
            'review_minutes' => 20];
    }

    /**
     * Applies one reviewed batch. The plan is recomputed under the same rules and must equal the reviewed plan.
     * @param array<string,mixed> $request
     * @return array{imported:int,linked:int,skipped:int,omitted:int}
     */
    public function commit(#[\SensitiveParameter] array $request, #[\SensitiveParameter] string $token): array
    {
        $actor = $this->actor();
        $request = self::request($request);
        $reason = $this->reason($request['reason']);
        $ticket = $this->ticket($token, $actor, self::hash(self::reviewed($request)));
        $operation = new EntityId($ticket['operation_id']);
        $job = new EntityId($request['job_id'] ?? throw new InvalidArgumentException(
            trans('Queue the student import before processing it.'),
        ));
        $rows = $this->mapper->prepare($request['csv'], $request['mapping'], $request['delimiter'])['rows'];
        if (count($rows) > self::BATCH) {
            throw new InvalidArgumentException(trans('Process at most ten students per batch.'));
        }
        $work = function () use ($request, $reason, $ticket, $operation, $job, $rows, $actor): array {
            $this->actor($actor);
            if ($this->clock->now()->getTimestamp() >= $ticket['expires_at']) {
                throw new ConcurrentModificationException(trans('The student import review expired. Review it again.'));
            }
            $plan = $this->plan($rows, $request);
            if (!hash_equals($ticket['plan_hash'], self::hash($plan))) {
                throw new ConcurrentModificationException(trans(
                    'Students, people or source records changed after review. Review the import again.',
                ));
            }
            $counts = ['imported' => 0, 'linked' => 0, 'skipped' => 0, 'omitted' => 0];
            foreach ($plan as $item) {
                match ($item['action']) {
                    'create', 'link' => $this->import($item, $request, $operation, $job, $actor, $reason),
                    'update' => $this->correct($item, $operation, $actor, $reason),
                    default => null,
                };
                if ($request['verify'] && in_array($item['action'], ['create', 'link'], true)) {
                    // Verify as imported: the confirming staff member is the verifier, with the import reason.
                    $this->review->verifyWithinImport(
                        DerivedIdentity::from($operation, 'student-import.record.' . $item['row']),
                        $actor,
                        $reason,
                    );
                }
                $counts[match ($item['action']) {
                    'create' => 'imported',
                    'link', 'update' => 'linked',
                    'skip' => 'skipped',
                    default => 'omitted',
                }]++;
            }
            $this->audit->record($actor, 'student_import.batch_completed', $operation);
            $this->actor($actor);
            $this->verifyWritten($plan, $operation, $job);
            return $counts;
        };
        return $this->transactions->run($work);
    }

    /** @param array<string,mixed> $item */
    private function import(
        array $item,
        array $request,
        EntityId $operation,
        EntityId $job,
        EntityId $actor,
        #[\SensitiveParameter] string $reason,
    ): void {
        $row = StudentImportRow::from(['row' => $item['row']] + $item['values']);
        $record = DerivedIdentity::from($operation, 'student-import.record.' . $row->row);
        if ($item['action'] === 'create') {
            $person = $this->people->staff(
                DerivedIdentity::from($operation, 'student-import.person.' . $row->row),
                $row->givenName,
                $row->familyName,
                $row->email,
                $row->institutionalId,
            )->id;
        } else {
            $person = new EntityId($item['person_id']);
        }
        $facts = $item['facts'];
        $root = ImportedStudentRecord::root(new \Domain\Import\ValueObject\ImportedStudentRecordId($record->value));
        $this->ledger->append($root, StudentRecordWasImported::class, [
            'decision_id' => $record->value,
            'source' => $request['source'],
            // The other system's own identifier; not an etsis identifier.
            'source_record' => $row->externalId,
            'job_id' => $job->value,
            'person_id' => $person->value,
            'person_created' => $item['action'] === 'create',
            'facts' => $facts,
        ], $record, $actor, $reason);
        $now = $this->clock->now()->getTimestamp();
        $this->imports->insert([
            'id' => $record->value,
            'source' => $request['source'],
            'external_id' => $row->externalId,
            'external_key' => mb_strtolower($row->externalId),
            'person_id' => $person->value,
            'person_created' => $item['action'] === 'create' ? 1 : 0,
            'program_id' => $facts['program_id'],
            'start_term_id' => $facts['start_term_id'],
            'status' => $facts['status'],
            'end_term_id' => $facts['end_term_id'],
            'state' => 'unverified',
            'version' => 1,
            'content_hash' => self::content($row),
            'job_id' => $job->value,
            'imported_by' => $actor->value,
            'imported_at' => $now,
            'updated_at' => $now,
            'decided_by' => null,
            'decided_at' => null,
            'student_id' => null,
            'assignment_id' => null,
        ]);
        $this->audit->record($actor, 'student_import.record_imported', $record);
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
        $row = StudentImportRow::from(['row' => $item['row']] + $item['values']);
        if ($current['state'] !== 'unverified' || (int) $current['version'] !== $item['version']) {
            throw new ConcurrentModificationException(trans('The imported student record changed. Review it again.'));
        }
        $changes = ['content_hash' => self::content($row), 'updated_at' => $this->clock->now()->getTimestamp()];
        $version = (int) $current['version'];
        if ($item['before'] !== $item['facts']) {
            $root = $this->ledger->load($id);
            if ($root->playhead() !== $version || $root->currentFacts() !== $item['before']) {
                throw new ConcurrentModificationException(
                    trans('The imported student record changed. Review it again.'),
                );
            }
            $this->ledger->append($root, ImportedStudentRecordWasCorrected::class, [
                'decision_id' => DerivedIdentity::from($operation, 'student-import.correct.' . $id->value)->value,
                'previous_decision_id' => $root->decision(),
                'before' => $item['before'],
                'after' => $item['facts'],
            ], DerivedIdentity::from($operation, 'student-import.correct.' . $id->value), $actor, $reason);
            $changes += $item['facts'] + ['version' => $version + 1];
        }
        if ($item['name'] !== null) {
            $person = new EntityId($current['person_id']);
            $view = $this->profiles->view($person);
            $this->profiles->save(
                $person,
                $row->givenName,
                $row->familyName,
                $view['person']->directoryRestricted,
                $view['revision'],
                $reason,
            );
        }
        $this->imports->update($id, $version, $changes);
        $this->audit->record($actor, 'student_import.record_updated', $id);
    }

    /**
     * @param list<array<string,mixed>> $rows
     * @param array<string,mixed> $request
     * @return list<array<string,mixed>>
     */
    private function plan(array $rows, array $request): array
    {
        $parsed = [];
        foreach ($rows as $input) {
            try {
                $parsed[] = StudentImportRow::from($input);
            } catch (InvalidArgumentException $error) {
                $parsed[] = ['row' => $input['row'], 'message' => $error->getMessage(),
                    'external_id' => mb_substr(trim((string) ($input['external_id'] ?? '')), 0, 80)];
            }
        }
        $valid = array_values(array_filter($parsed, static fn($r): bool => $r instanceof StudentImportRow));
        $programs = $this->imports->programs(array_map(static fn(StudentImportRow $r) => $r->programCode, $valid));
        $terms = $this->imports->terms(array_values(array_filter(array_merge(
            array_map(static fn(StudentImportRow $r) => $r->startTermCode, $valid),
            array_map(static fn(StudentImportRow $r) => $r->endTermCode, $valid),
        ))));
        $existing = $this->imports->bySource($request['source'], array_map(
            static fn(StudentImportRow $r) => $r->externalId,
            $valid,
        ));
        $people = $this->imports->peopleByEmail(array_map(static fn(StudentImportRow $r) => $r->email, $valid));
        $open = $this->imports->openForPeople(array_column($people, 'person_id'));
        $choices = $request['choices'];
        $externalCount = $emailCount = [];
        foreach ($valid as $row) {
            if (($choices[$row->externalId]['action'] ?? null) === 'skip') {
                continue; // A row left out no longer competes with the others.
            }
            $key = mb_strtolower($row->externalId);
            $externalCount[$key] = ($externalCount[$key] ?? 0) + 1;
            $emailCount[$row->email] = ($emailCount[$row->email] ?? 0) + 1;
        }
        $plan = [];
        foreach ($parsed as $row) {
            if (!$row instanceof StudentImportRow) {
                $omit = $row['external_id'] !== '' && ($choices[$row['external_id']]['action'] ?? null) === 'skip';
                $plan[] = ['row' => $row['row'], 'external_id' => $row['external_id'],
                    'action' => $omit ? 'omitted' : 'invalid',
                    'message' => $omit ? trans('Left out of this import.') : $row['message']];
                continue;
            }
            // Batch processing renumbers rows; keep the record number out of the reviewed facts.
            $item = ['row' => $row->row, 'external_id' => $row->externalId,
                'values' => array_diff_key($row->values(), ['row' => true])];
            $choice = $choices[$row->externalId] ?? null;
            $decided = $this->decide($row, $request['mode'], $choice, [
                'program' => $programs[$row->programCode] ?? [],
                'start' => $terms[$row->startTermCode] ?? null,
                'end' => $row->endTermCode === null ? null : ($terms[$row->endTermCode] ?? false),
                'existing' => $existing[mb_strtolower($row->externalId)] ?? [],
                'person' => $people[$row->email] ?? null,
                'open' => isset($people[$row->email]) ? ($open[$people[$row->email]['person_id']] ?? []) : [],
                'duplicate_source' => ($externalCount[mb_strtolower($row->externalId)] ?? 0) > 1,
                'duplicate_email' => ($emailCount[$row->email] ?? 0) > 1,
            ]);
            if ($request['verify'] && $decided['action'] === 'create') {
                $decided['message'] = trans('Create a new person and verify this student as imported.');
            } elseif ($request['verify'] && $decided['action'] === 'link') {
                $decided['message'] = trans('Link the existing person and verify this student as imported.');
            }
            $plan[] = $item + $decided;
        }
        return $plan;
    }

    /**
     * @param array{action:string,person_id:?string}|null $choice
     * @param array<string,mixed> $context
     * @return array<string,mixed>
     */
    private function decide(StudentImportRow $row, string $mode, ?array $choice, array $context): array
    {
        $conflict = static fn(string $message): array => ['action' => 'conflict', 'message' => $message];
        if (($choice['action'] ?? null) === 'skip') {
            return ['action' => 'omitted', 'message' => trans('Left out of this import.')];
        }
        if ($context['duplicate_source']) {
            return $conflict(trans(
                'Another row uses this source ID, perhaps in different letter case. Leave one out.',
            ));
        }
        if ($context['duplicate_email']) {
            return $conflict(trans(
                'Another row imports the same person. Import one program per student; add other programs from the ' .
                'student record after verification.',
            ));
        }
        if (count($context['program']) !== 1) {
            return $conflict(count($context['program']) > 1
                ? trans('Several programs use this code.')
                : trans('No program uses this code. Import or create the program first.'));
        }
        if ($context['start'] === null) {
            return $conflict(trans('No term uses this start term code.'));
        }
        if ($context['end'] === false) {
            return $conflict(trans('No term uses this end term code.'));
        }
        $facts = [
            'program_id' => $context['program'][0]['id'],
            'start_term_id' => $context['start']['id'],
            'status' => $row->status,
            'end_term_id' => $context['end']['id'] ?? null,
        ];
        $existing = $context['existing'];
        if ($mode === 'update') {
            if ($existing === []) {
                return ['action' => 'omitted', 'message' => trans(
                    'This source has not imported this student before. Update mode never creates records.',
                )];
            }
            $record = $existing[0];
            if (count($existing) > 1 || $record['external_id'] !== $row->externalId) {
                return $conflict(trans('The recorded source ID differs in letter case. Correct the source file.'));
            }
            if ($record['state'] === 'verified') {
                return $conflict(trans(
                    'This student is verified. Change the program, start term or status from the student record.',
                ));
            }
            if ($record['state'] !== 'unverified') {
                return $conflict(trans('This imported record was rejected. It cannot be updated.'));
            }
            $person = $this->imports->person(new EntityId($record['person_id']));
            if ($person === null) {
                return $conflict(trans('The imported person is unavailable.'));
            }
            if ($person['email'] !== $row->email) {
                return $conflict(trans(
                    'Email changes are not imported. Change the email from the person\'s own account settings.',
                ));
            }
            if ($row->institutionalId !== null && $row->institutionalId !== $person['institutional_id']) {
                return $conflict(trans('Institutional ID changes are not imported. Use the person record.'));
            }
            $before = [
                'program_id' => $record['program_id'],
                'start_term_id' => $record['start_term_id'],
                'status' => $record['status'],
                'end_term_id' => $record['end_term_id'],
            ];
            $name = $person['given_name'] !== $row->givenName || $person['family_name'] !== $row->familyName
            ? ['before' => [$person['given_name'], $person['family_name']],
                    'after' => [$row->givenName, $row->familyName]]
            : null;
            if ($name !== null && !$this->can('admin:edit:user')) {
                return $conflict(trans(
                    'Name changes need the account editing duty. Correct the name from the person record.',
                ));
            }
            if ($before === $facts && $name === null) {
                return ['action' => 'skip', 'record_id' => $record['id'], 'message' => trans('No changes.')];
            }
            return ['action' => 'update', 'record_id' => $record['id'], 'version' => (int) $record['version'],
                'before' => $before, 'facts' => $facts, 'name' => $name, 'changes' => self::changes(
                    ['program_id' => $record['program_code'], 'start_term_id' => $record['start_term_code'],
                        'status' => $record['status'], 'end_term_id' => $record['end_term_code']],
                    ['program_id' => $context['program'][0]['code'], 'start_term_id' => $context['start']['code'],
                        'status' => $row->status, 'end_term_id' => $row->endTermCode === null ? null
                            : $context['end']['code']],
                ),
                'message' => trans('Update this unverified imported record.')];
        }
        if ($existing !== []) {
            return $conflict(trans(
                'This source already imported this student. Choose Update records from this source to change it.',
            ));
        }
        $person = $context['person'];
        if ($person === null) {
            if (($choice['action'] ?? null) === 'link') {
                return $conflict(trans('The selected person no longer matches. Remove the link and review again.'));
            }
            if ($row->institutionalId !== null && !$this->assigns()) {
                return $conflict(trans(
                    'Assigning institutional IDs needs the ID assignment duty. Leave the column out.',
                ));
            }
            return ['action' => 'create', 'facts' => $facts, 'person_id' => null,
                'message' => trans('Create a new person and an unverified imported student record.')];
        }
        $match = ['person_id' => $person['person_id'], 'name' => $person['given_name'] . ' ' . $person['family_name'],
            'institutional_id' => $person['institutional_id']];
        if ($person['student_id'] !== null) {
            return $conflict(trans(
                'This person is already a student. Add programs from the student record instead.',
            )) + ['match' => $match];
        }
        if ($context['open'] !== []) {
            return $conflict(trans('Another imported record already names this person.')) + ['match' => $match];
        }
        if ($row->institutionalId !== null && $row->institutionalId !== $person['institutional_id']) {
            return $conflict(trans('The existing person has a different institutional ID.')) + ['match' => $match];
        }
        if (($choice['action'] ?? null) === 'link' && ($choice['person_id'] ?? null) === $person['person_id']) {
            return ['action' => 'link', 'facts' => $facts, 'person_id' => $person['person_id'], 'match' => $match,
                'message' => trans('Link the existing person and create an unverified imported student record.')];
        }
        return ['action' => 'conflict', 'match' => $match, 'message' => trans(
            'An existing person uses this email. Approve linking that person, or leave this row out. People are ' .
            'never merged automatically.',
        )];
    }

    /** Display codes, not internal identifiers. @return list<array{field:string,before:?string,after:?string}> */
    private static function changes(array $before, array $after): array
    {
        $out = [];
        foreach (ImportedStudentRecord::FACTS as $field) {
            if ($before[$field] !== $after[$field]) {
                $out[] = ['field' => $field, 'before' => $before[$field], 'after' => $after[$field]];
            }
        }
        return $out;
    }

    /** Rereads every record this batch wrote; the saved state must be exactly what was reviewed. */
    private function verifyWritten(array $plan, EntityId $operation, EntityId $job): void
    {
        foreach ($plan as $item) {
            if (in_array($item['action'], ['create', 'link'], true)) {
                $id = DerivedIdentity::from($operation, 'student-import.record.' . $item['row']);
                $record = $this->imports->record($id);
                $verified = $record !== null && $record['state'] === 'verified' && (int) $record['version'] === 2;
                $ok = $record !== null && ($record['state'] === 'unverified' && (int) $record['version'] === 1 ||
                    $verified) &&
                $record['job_id'] === $job->value && $record['external_id'] === $item['external_id'] &&
                ($item['action'] === 'create' || $record['person_id'] === $item['person_id']);
            } elseif ($item['action'] === 'update') {
                $record = $this->imports->record(new EntityId($item['record_id']));
                $ok = $record !== null && $record['state'] === 'unverified' &&
                (int) $record['version'] === $item['version'] + ($item['before'] !== $item['facts'] ? 1 : 0);
            } else {
                continue;
            }
            if ($ok) {
                foreach (ImportedStudentRecord::FACTS as $field) {
                    $ok = $ok && $record[$field] === $item['facts'][$field];
                }
            }
            if (!$ok) {
                throw new ConcurrentModificationException(
                    trans('The imported students changed before saving completed.'),
                );
            }
        }
    }

    /** @return array<string,int> */
    private static function counts(array $plan): array
    {
        $counts = array_fill_keys(['create', 'link', 'update', 'skip', 'omitted', 'conflict', 'invalid'], 0);
        foreach ($plan as $item) {
            $counts[$item['action']]++;
        }
        return $counts;
    }

    private static function content(StudentImportRow $row): string
    {
        return hash('sha256', json_encode(array_diff_key($row->values(), ['row' => true]), JSON_THROW_ON_ERROR));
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
        if (
            !is_string($source) || preg_match('/^[A-Za-z0-9._-]{1,80}$/D', $source) !== 1 ||
            !is_string($request['csv'] ?? null) || !is_array($request['mapping'] ?? null) ||
            !is_string($request['delimiter'] ?? ',') || !is_string($request['reason'] ?? '') ||
            !in_array($mode, self::MODES, true) || !is_array($choices) || !array_is_list($choices) ||
            count($choices) > 5000 ||
            (isset($request['job_id']) && !is_string($request['job_id'])) || !is_bool($request['verify'] ?? false)
        ) {
            throw new InvalidArgumentException(trans(
                'Choose a source name of up to 80 letters, numbers, dots or hyphens, a CSV and an import mode.',
            ));
        }
        $selected = [];
        foreach ($choices as $choice) {
            if (
                !is_array($choice) || !is_string($choice['external_id'] ?? null) ||
                !in_array($choice['action'] ?? null, ['link', 'skip'], true) ||
                isset($selected[$choice['external_id']]) ||
                ($choice['action'] === 'link' && !is_string($choice['person_id'] ?? null))
            ) {
                throw new InvalidArgumentException(trans('A row choice is invalid.'));
            }
            if ($choice['action'] === 'link') {
                new EntityId($choice['person_id']);
            }
            $selected[$choice['external_id']] = [
                'action' => $choice['action'],
                'person_id' => $choice['action'] === 'link' ? $choice['person_id'] : null,
            ];
        }
        ksort($selected, SORT_STRING);
        if (isset($request['job_id'])) {
            new EntityId($request['job_id']);
        }
        return [
            'source' => strtolower($source),
            'csv' => $request['csv'],
            'mapping' => $request['mapping'],
            'delimiter' => $request['delimiter'] ?? ',',
            'reason' => $request['reason'] ?? '',
            'mode' => $mode,
            // Verifying while importing applies to new records only; update mode never verifies.
            'verify' => $mode === 'add' && ($request['verify'] ?? false),
            'choices' => $selected,
        ] + (isset($request['job_id']) ? ['job_id' => $request['job_id']] : []);
    }

    /** The reviewed request without the file bytes, so batches can be checked against their own slice. */
    private static function reviewed(array $request): array
    {
        return [$request['source'], $request['mapping'], $request['delimiter'], $request['mode'],
            hash('sha256', $request['reason']), $request['choices'], $request['verify']];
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
                !is_array($ticket) || count($ticket) !== 6 || ($ticket['purpose'] ?? null) !== 'student-import' ||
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
                ['field' => 'review_token', 'message' => trans('Review the student import again.')],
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

    private function assigns(): bool
    {
        return $this->can('sis:person:assign-id');
    }

    private function can(string $permission): bool
    {
        try {
            $this->access->requirePermission($permission);
            return true;
        } catch (AccessDeniedException) {
            return false;
        }
    }

    private function actor(?EntityId $expected = null): EntityId
    {
        $actor = $this->access->requirePermission('sis:import:manage');
        foreach (['sis:person:manage', 'sis:registration:manage'] as $duty) {
            if ($this->access->requirePermission($duty)->value !== $actor->value) {
                throw new AccessDeniedException(trans('The student import authority changed.'));
            }
        }
        if ($expected !== null && $expected->value !== $actor->value) {
            throw new AccessDeniedException(trans('The student import authority changed.'));
        }
        return $actor;
    }
}
