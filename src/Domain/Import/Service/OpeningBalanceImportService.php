<?php

declare(strict_types=1);

namespace Domain\Import\Service;

use Domain\Audit\Repository\AuditTrail;
use Domain\Communications\Service\MessageCipher;
use Domain\Finance\Service\LedgerControl;
use Domain\Import\Event\ImportedOpeningBalanceWasCorrected;
use Domain\Import\Event\OpeningBalanceWasImported;
use Domain\Import\ImportedOpeningBalanceRecord;
use Domain\Import\Repository\OpeningBalanceImportRepository;
use Domain\Import\ValueObject\ImportedOpeningBalanceRecordId;
use Domain\Import\ValueObject\OpeningBalanceImportRow;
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
 * Reviewed import of opening balances: each verified student's whole balance in the other system, one row per term
 * and currency, as on the other system's cutover date. The confirming staff member enters the worksheet's total owed
 * and total credit separately, and the file must match both exactly. Rows wait unverified and are on no account until
 * staff verify them; with "verify as imported", rows that passed every check are verified while the import runs.
 * The other system's individual charges and payments are never recreated.
 */
final readonly class OpeningBalanceImportService
{
    public const string TARGET = 'opening_balances';
    public const array MODES = ['add', 'update'];
    /** Processing batch: each batch is one transaction. */
    public const int BATCH = 25;

    public function __construct(
        private CourseHistoryCsvMapper $mapper,
        private OpeningBalanceImportRepository $imports,
        private ImportedOpeningBalanceLedger $ledger,
        private ImportedOpeningBalanceReview $review,
        private LedgerControl $control,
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
            $this->control,
            $access,
            $this->transactions,
            $this->audit,
            $this->cipher,
            $this->clock,
        );
    }

    /**
     * Batches recheck their own slice; the worksheet totals are checked against the whole file at review.
     * @param array<string,mixed> $request source, csv, mapping, delimiter, reason, mode, verify, choices, currency,
     *     worksheet, total_owed, total_credit, counterpart
     * @return array<string,mixed>
     */
    public function preview(#[\SensitiveParameter] array $request, bool $batch = false): array
    {
        $request = self::request($request);
        $actor = $this->actor($request);
        $fields = OpeningBalanceImportRow::FIELDS;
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
                'fields' => $fields, 'totals' => null];
        }
        $counterpart = $this->counterpart($request);
        $plan = $this->plan($prepared['rows'], $request, $counterpart);
        $summary = self::counts($plan);
        $totals = self::totals($plan, $request);
        $ready = $summary['conflict'] === 0 && $summary['invalid'] === 0 &&
        ($batch || ($totals['matches'] && $summary['create'] + $summary['update'] > 0));
        $token = null;
        if ($ready) {
            $this->reason($request['reason']);
            $token = $this->cipher->seal(json_encode([
                'purpose' => 'opening-balance-import',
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
            'review_minutes' => 20, 'fields' => $fields, 'totals' => $batch ? null : $totals];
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
        $fields = OpeningBalanceImportRow::FIELDS;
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
        return $this->transactions->run(function () use ($request, $reason, $ticket, $operation, $job, $rows, $actor) {
            $this->actor($request, $actor);
            if ($this->clock->now()->getTimestamp() >= $ticket['expires_at']) {
                throw new ConcurrentModificationException(trans('The import review expired. Review it again.'));
            }
            $plan = $this->plan($rows, $request, $this->counterpart($request));
            if (!hash_equals($ticket['plan_hash'], self::hash($plan))) {
                throw new ConcurrentModificationException(trans(
                    'Students, terms, accounts or source records changed after review. Review the import again.',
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
            $this->audit->record($actor, 'opening_balance_import.batch_completed', $operation);
            $this->actor($request, $actor);
            return $counts;
        });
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
        $record = DerivedIdentity::from($operation, 'opening-balance.record.' . $item['row']);
        $facts = $item['facts'];
        $root = ImportedOpeningBalanceRecord::root(new ImportedOpeningBalanceRecordId($record->value));
        $this->ledger->append($root, OpeningBalanceWasImported::class, [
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
            'account_id' => null,
            'operation_id' => null,
        ] + $facts);
        $this->audit->record($actor, 'opening_balance_import.record_imported', $record);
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
        $decision = DerivedIdentity::from($operation, 'opening-balance.correct.' . $id->value);
        $this->ledger->append($root, ImportedOpeningBalanceWasCorrected::class, [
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
        $this->audit->record($actor, 'opening_balance_import.record_updated', $id);
    }

    /**
     * The opening balance account named at the import step. It is required when the currency already has active
     * accounting, so each verified balance posts its journal against it.
     * @return array<string,string>|null
     */
    private function counterpart(array $request): ?array
    {
        $book = $this->control->book($request['currency']);
        $status = $book === null ? null : ($book['definition']['conversion']['status'] ?? 'active');
        if ($status !== null && $status !== 'active') {
            throw new ValidationException([['field' => 'currency', 'message' => trans(
                'An accounting conversion for this currency is in progress. Import opening balances after it is ' .
                'complete.',
            )]]);
        }
        if ($request['counterpart'] === '') {
            if ($status === 'active') {
                throw new ValidationException([['field' => 'counterpart', 'message' => trans(
                    'This currency has active accounting. Enter the opening balance account code, such as an ' .
                    'opening balance equity account.',
                )]]);
            }
            return null;
        }
        $account = $this->imports->ledgerAccount($request['counterpart']);
        if (
            $account === null || $account['currency'] !== $request['currency'] ||
            !in_array($account['kind'], ['asset', 'equity'], true) ||
            ($book !== null && $account['id'] === $book['definition']['receivable']['id'])
        ) {
            throw new ValidationException([['field' => 'counterpart', 'message' => trans(
                'Use the code of an asset or equity account in this currency that is not the receivable control.',
            )]]);
        }
        return $account;
    }

    /**
     * @param list<array<string,mixed>> $rows
     * @param array<string,mixed> $request
     * @param array<string,string>|null $counterpart
     * @return list<array<string,mixed>>
     */
    private function plan(array $rows, array $request, ?array $counterpart): array
    {
        $parsed = [];
        foreach ($rows as $input) {
            try {
                $parsed[] = OpeningBalanceImportRow::from($input);
            } catch (InvalidArgumentException $error) {
                $parsed[] = ['row' => $input['row'], 'message' => $error->getMessage(),
                    'external_id' => mb_substr(trim((string) ($input['external_id'] ?? '')), 0, 80)];
            }
        }
        $valid = array_values(array_filter($parsed, static fn($r): bool => $r instanceof OpeningBalanceImportRow));
        $choices = $request['choices'];
        $kept = array_values(array_filter(
            $valid,
            static fn(OpeningBalanceImportRow $r): bool => ($choices[$r->externalId] ?? null) !== 'skip',
        ));
        $terms = $this->imports->terms(array_map(static fn($r) => $r->termCode, $valid));
        $imported = $this->imports->importedStudents($request['source'], array_values(array_filter(array_map(
            static fn($r) => $r->studentSourceId === null ? null : mb_strtolower($r->studentSourceId),
            $valid,
        ))));
        $byId = $this->imports->studentsByInstitutionalId(array_values(array_filter(
            array_map(static fn($r) => $r->institutionalId, $valid),
        )));
        $existing = $this->imports->bySource(
            $request['source'],
            array_map(static fn($r) => mb_strtolower($r->externalId), $valid),
        );
        $externalCount = [];
        foreach ($kept as $row) {
            $key = mb_strtolower($row->externalId);
            $externalCount[$key] = ($externalCount[$key] ?? 0) + 1;
        }
        $students = [];
        foreach ($valid as $row) {
            $students[$row->row] = $this->student($row, $imported, $byId);
        }
        $known = array_values(array_unique(array_filter(array_map(
            static fn(array $s): ?string => $s['student_id'] ?? null,
            $students,
        ))));
        $positions = $this->imports->positions($known);
        $inFile = [];
        foreach ($kept as $row) {
            $student = $students[$row->row]['student_id'] ?? null;
            $term = $terms[$row->termCode] ?? null;
            if ($student !== null && $term !== null) {
                $key = $student . '|' . $term['id'];
                $inFile[$key] = ($inFile[$key] ?? 0) + 1;
            }
        }
        $today = $this->clock->now()->format('Y-m-d');
        $plan = [];
        foreach ($parsed as $row) {
            if (!$row instanceof OpeningBalanceImportRow) {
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
            $plan[] = $item + $this->decide($row, $request, [
                'student' => $students[$row->row],
                'term' => $terms[$row->termCode] ?? null,
                'existing' => $existing[mb_strtolower($row->externalId)] ?? [],
                'duplicate_source' => ($externalCount[mb_strtolower($row->externalId)] ?? 0) > 1,
                'positions' => $positions,
                'in_file' => $inFile,
                'today' => $today,
                'counterpart' => $counterpart['id'] ?? null,
            ]);
        }
        return $plan;
    }

    /**
     * @param array<string,list<array<string,mixed>>> $imported
     * @param array<string,string> $byId
     * @return array<string,mixed>
     */
    private function student(OpeningBalanceImportRow $row, array $imported, array $byId): array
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
            return ['student_id' => $found[0]['student_id']];
        }
        $found = $byId[$row->institutionalId] ?? null;
        return $found === null ? ['problem' => trans('No student has this institutional ID.')]
        : ['student_id' => $found];
    }

    /** @param array<string,mixed> $context @return array<string,mixed> */
    private function decide(OpeningBalanceImportRow $row, array $request, array $context): array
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
        if ($row->currency !== $request['currency']) {
            return $conflict(trans('This import is for another currency. Import each currency in its own file.'));
        }
        if ($row->asOf > $context['today']) {
            return $conflict(trans('A balance date cannot be in the future.'));
        }
        $key = $student['student_id'] . '|' . $term['id'];
        $account = $context['positions']['accounts'][$key] ?? null;
        if ($account !== null && $account['currency'] !== $row->currency) {
            return $conflict(trans(
                'The student\'s account for this term uses another currency. Choose another term.',
            ));
        }
        // A file naming one student and term twice is corrected before import, so every batch sees the same plan.
        if (($context['in_file'][$key] ?? 0) > 1) {
            return $conflict(trans(
                'Another row has this student and term. Combine them into one balance or leave one out.',
            ));
        }
        $facts = [
            'student_id' => $student['student_id'],
            'term_id' => $term['id'],
            'currency' => $row->currency,
            'amount_minor' => $row->amountMinor,
            'as_of' => $row->asOf,
            'memo' => $row->memo,
            'counterpart_id' => $context['counterpart'],
            'worksheet' => $request['worksheet'],
        ];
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
                return $conflict(trans(
                    'This balance is verified. Reverse or credit it from the student account instead.',
                ));
            }
            if ($record['state'] !== 'unverified') {
                return $conflict(trans('This imported row was rejected. It cannot be updated.'));
            }
            $before = ImportedOpeningBalanceReview::facts($record);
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
        $hold = ($context['positions']['imported'][$key] ?? 0) > 0
        ? trans('The student already has an imported opening balance for this term. Review it before verifying.')
        : null;
        return ['action' => 'create', 'facts' => $facts, 'hold' => $hold !== null,
            'message' => $hold ?? match (true) {
                $row->amountMinor === 0 => trans('Record a zero balance. Nothing is posted.'),
                $request['verify'] => trans('Import and verify.'),
                default => trans('Import as unverified.'),
            }];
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
     * The file's totals owed and credit, over every row that is not left out, against the worksheet totals.
     * @return array{owed_minor:int,credit_minor:int,expected_owed_minor:int,expected_credit_minor:int,
     *     matches:bool,currency:string}
     */
    private static function totals(array $plan, array $request): array
    {
        $owed = $credit = 0;
        foreach ($plan as $item) {
            if (in_array($item['action'], ['omitted', 'invalid'], true)) {
                continue;
            }
            $amount = (int) ($item['values']['amount_minor'] ?? 0);
            $owed += max(0, $amount);
            $credit += max(0, -$amount);
        }
        return ['owed_minor' => $owed, 'credit_minor' => $credit, 'expected_owed_minor' => $request['total_owed'],
            'expected_credit_minor' => $request['total_credit'], 'currency' => $request['currency'],
            'matches' => $owed === $request['total_owed'] && $credit === $request['total_credit']];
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
        $currency = is_string($request['currency'] ?? null) ? strtoupper(trim($request['currency'])) : '';
        $worksheet = is_string($request['worksheet'] ?? null) ? trim($request['worksheet']) : '';
        $counterpart = is_string($request['counterpart'] ?? null) ? trim($request['counterpart']) : null;
        if (
            !is_string($source) || preg_match('/^[A-Za-z0-9._-]{1,80}$/D', $source) !== 1 ||
            !is_string($request['csv'] ?? null) || !is_array($request['mapping'] ?? null) ||
            !is_string($request['delimiter'] ?? ',') || !is_string($request['reason'] ?? '') ||
            !in_array($mode, self::MODES, true) || !is_array($choices) || !array_is_list($choices) ||
            count($choices) > 5000 || !is_bool($request['verify'] ?? false) || $counterpart === null ||
            mb_strlen($counterpart) > 80 || (isset($request['job_id']) && !is_string($request['job_id'])) ||
            !is_string($request['total_owed'] ?? null) || !is_string($request['total_credit'] ?? null)
        ) {
            throw new InvalidArgumentException(trans(
                'Choose a source name of up to 80 letters, numbers, dots or hyphens, a CSV, a mode and the ' .
                'worksheet totals.',
            ));
        }
        $digits = OpeningBalanceImportRow::subunit($currency) ?? throw new ValidationException([[
            'field' => 'currency', 'message' => trans('Use a three-letter ISO currency code, such as USD.'),
        ]]);
        if (
            $worksheet === '' || mb_strlen($worksheet) > 80 || preg_match('/[\x00-\x1F\x7F]/u', $worksheet) === 1
            || \Domain\Import\ValueObject\SpreadsheetText::isFormula($worksheet)
        ) {
            throw new ValidationException([['field' => 'worksheet', 'message' => trans(
                'Enter the approved worksheet reference, up to 80 printable characters.',
            )]]);
        }
        $totals = [];
        foreach (['total_owed', 'total_credit'] as $field) {
            try {
                $totals[$field] = OpeningBalanceImportRow::amount($request[$field], $digits);
            } catch (InvalidArgumentException $error) {
                throw new ValidationException([['field' => $field, 'message' => $error->getMessage()]]);
            }
            if ($totals[$field] < 0 || trim($request[$field]) === '') {
                throw new ValidationException([['field' => $field, 'message' => trans(
                    'Enter the worksheet total as a positive amount, or 0.',
                )]]);
            }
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
            'source' => strtolower($source),
            'csv' => $request['csv'],
            'mapping' => $request['mapping'],
            'delimiter' => $request['delimiter'] ?? ',',
            'reason' => $request['reason'] ?? '',
            'mode' => $mode,
            // Verifying while importing applies to new rows only; update mode never verifies.
            'verify' => $mode === 'add' && ($request['verify'] ?? false),
            'choices' => $selected,
            'currency' => $currency,
            'worksheet' => $worksheet,
            'counterpart' => $counterpart,
            'total_owed' => $totals['total_owed'],
            'total_credit' => $totals['total_credit'],
        ] + (isset($request['job_id']) ? ['job_id' => $request['job_id']] : []);
    }

    /** The reviewed request without the file bytes, so batches can be checked against their own slice. */
    private static function reviewed(array $request): array
    {
        return [$request['source'], $request['mapping'], $request['delimiter'], $request['mode'], $request['verify'],
            hash('sha256', $request['reason']), $request['choices'], $request['currency'], $request['worksheet'],
            $request['counterpart'], $request['total_owed'], $request['total_credit']];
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
                ($ticket['purpose'] ?? null) !== 'opening-balance-import' ||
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

    /** Importing needs the import duty, student read and finance read; verifying while importing also posting. */
    private function actor(array $request, ?EntityId $expected = null): EntityId
    {
        $actor = $this->access->requirePermission('sis:import:manage');
        foreach (self::duties($request['verify']) as $duty) {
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
    public static function duties(bool $verify): array
    {
        return ['sis:student:read', 'sis:finance:read', ...($verify ? ['sis:finance:post'] : [])];
    }
}
