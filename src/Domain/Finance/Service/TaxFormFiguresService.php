<?php

declare(strict_types=1);

namespace Domain\Finance\Service;

use DateTimeImmutable;
use DateTimeZone;
use Domain\Audit\Repository\AuditTrail;
use Domain\Finance\Enum\ChargeSource;
use Domain\Finance\Enum\EntryType;
use Domain\Finance\Repository\TaxFormFigureRepository;
use Domain\Finance\ValueObject\TaxFilerDetails;
use Domain\Person\Repository\AddressBookRepository;
use Domain\Person\Service\PersonSsnReader;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Exception\ValidationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\Service\InstitutionIdentity;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/**
 * Yearly Form 1098-T figures for the student accounts office: a paged list, one student's working, a printable
 * student copy with a truncated TIN, and the filer export, the only place the whole TIN appears. Filing with the
 * IRS and electronic furnishing stay with the institution.
 */
final readonly class TaxFormFiguresService
{
    public const array READ = ['sis:student:read', 'sis:finance:read', 'sis:finance:tax-forms'];
    public const string TIN = 'sis:person:ssn:read';
    public const array EXCLUSIONS = ['nonresident_alien', 'no_academic_credit', 'billing_arrangement',
        'waived_or_scholarships'];
    /** The IRS asks for the student's permanent address; a temporary one only when it is unknown. */
    private const array ADDRESS_ORDER = ['home', 'mailing', 'billing', 'other', 'campus'];
    private const int EXPORT_BATCH = 200;
    private const int EXPORT_MAXIMUM = 100000;

    public function __construct(
        private TaxFormFigureRepository $figures,
        private AddressBookRepository $addresses,
        private PersonSsnReader $ssn,
        private InstitutionIdentity $institution,
        private StudentAccess $access,
        private AuditTrail $audit,
        private UnitOfWork $transactions,
        private Clock $clock,
    ) {
    }

    /** @param list<string> $permissions */
    private function actor(array $permissions = self::READ): EntityId
    {
        $actor = $this->access->authenticatedUserId();
        foreach ($permissions as $permission) {
            if ($this->access->requirePermission($permission)->value !== $actor->value) {
                throw new AccessDeniedException();
            }
        }
        return $actor;
    }

    private function now(): DateTimeImmutable
    {
        return $this->clock->now();
    }

    private function stamp(): string
    {
        return $this->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }

    private function calculator(): TaxForm1098TCalculator
    {
        return new TaxForm1098TCalculator($this->now()->getTimezone());
    }

    private function year(int $year): int
    {
        if ($year < 2000 || $year > (int) $this->now()->format('Y')) {
            throw new ValidationException([['field' => 'year', 'message' => trans(
                'Choose a tax year from 2000 to this year.'
            )]]);
        }
        return $year;
    }

    private function reason(#[\SensitiveParameter] string $reason): string
    {
        $reason = trim($reason);
        if (
            $reason === '' || !mb_check_encoding($reason, 'UTF-8') || mb_strlen($reason) > 500
            || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $reason) === 1
            || preg_match('/[0-9]{3}[\s-]?[0-9]{2}[\s-]?[0-9]{4}/', $reason) === 1
        ) {
            throw new ValidationException([['field' => 'reason', 'message' => trans(
                'Enter a reason of up to 500 characters, without a tax number or other nine-digit number.'
            )]]);
        }
        return $reason;
    }

    private function filerDetails(): ?TaxFilerDetails
    {
        return TaxFilerDetails::fromStored($this->figures->filer()['data']);
    }

    /** Staff never work out or release their own form. */
    private function notOwn(array $student, EntityId $actor): void
    {
        if ($student['owner_user_id'] !== null && $student['owner_user_id'] === $actor->value) {
            throw new AccessDeniedException();
        }
    }

    /**
     * @param list<array<string,mixed>> $students
     * @return array<string,array<string,mixed>>
     */
    private function compute(int $year, array $students, bool $lines = false): array
    {
        $ids = array_column($students, 'student_id');
        $calculator = $this->calculator();
        $postings = $this->figures->postings($ids, $calculator->startOf($year + 1));
        $classified = $this->figures->classifications($ids);
        $adjustments = $this->figures->adjustments($ids, $year);
        $filer = $this->filerDetails();
        $halfTime = array_flip($this->figures->halfTime($ids, $year, $filer?->halfTimeBands ?? []));
        $graduate = array_flip($this->figures->graduate($ids, $year, $filer?->graduateLevels ?? []));
        $results = [];
        foreach ($students as $student) {
            $id = $student['student_id'];
            $figures = $calculator->calculate($year, $postings[$id] ?? [], $classified);
            $adjustment = $adjustments[$id] ?? ['sequence' => 0, 'exclusion' => null, 'half_time' => null,
                'graduate' => null];
            $address = $this->address(new EntityId($student['person_id']));
            $result = [
                'student_id' => $id, 'institutional_id' => $student['institutional_id'],
                'name' => trim($student['given_name'] . ' ' . $student['family_name']),
                'given_name' => $student['given_name'], 'family_name' => $student['family_name'],
                'box1_minor' => $figures['box1'], 'box4_minor' => $figures['box4'],
                'box5_minor' => $figures['box5'], 'box6_minor' => $figures['box6'], 'box7' => $figures['box7'],
                'box8' => $adjustment['half_time'] ?? isset($halfTime[$id]),
                'box9' => $adjustment['graduate'] ?? isset($graduate[$id]),
                'box8_source' => $adjustment['half_time'] === null ? 'records' : 'staff',
                'box9_source' => $adjustment['graduate'] === null ? 'records' : 'staff',
                'exclusion' => $adjustment['exclusion'], 'adjustment_sequence' => $adjustment['sequence'],
                'status' => $adjustment['exclusion'] !== null ? 'excluded'
                    : ($figures['reportable'] ? 'form' : 'no_form'),
                'address_missing' => $address === null, 'other_currency' => $figures['other_currency'],
            ];
            if ($lines) {
                $result['summary'] = $figures['summary'];
                $result['lines'] = $figures['lines'];
                $result['lines_truncated'] = $figures['lines_truncated'];
                $result['address'] = $address;
                $result['person_id'] = $student['person_id'];
                $result['owner_user_id'] = $student['owner_user_id'];
            }
            $results[$id] = $result;
        }
        return $results;
    }

    /** The student's permanent address current today, or null when none is recorded. */
    private function address(EntityId $person): ?array
    {
        $today = $this->now()->format('Y-m-d');
        $current = array_filter(
            $this->addresses->current($person)?->addresses ?? [],
            static fn(array $a): bool => $a['valid_from'] <= $today
                && ($a['valid_until'] === null || $a['valid_until'] >= $today),
        );
        foreach (self::ADDRESS_ORDER as $purpose) {
            foreach ($current as $address) {
                if ($address['purpose'] === $purpose) {
                    return ['lines' => $address['lines'], 'city' => $address['locality'],
                        'region' => $address['region'], 'postal_code' => $address['postal_code'],
                        'country_code' => $address['country_code']];
                }
            }
        }
        return null;
    }

    /** One page of students with a posting recorded or reversed in the year. */
    public function page(int $year, ?EntityId $after = null): array
    {
        $actor = $this->actor();
        $year = $this->year($year);
        return $this->transactions->run(function () use ($actor, $year, $after): array {
            $calculator = $this->calculator();
            $students = $this->figures->candidates(
                $calculator->startOf($year),
                $calculator->startOf($year + 1),
                $after,
                TaxFormFigureRepository::PAGE + 1,
            );
            $more = count($students) > TaxFormFigureRepository::PAGE;
            $students = array_slice($students, 0, TaxFormFigureRepository::PAGE);
            $items = [];
            foreach ($this->compute($year, $students) as $id => $item) {
                $own = $students[array_search($id, array_column($students, 'student_id'), true)]['owner_user_id'];
                $items[] = $item + ['own' => $own !== null && $own === $actor->value];
            }
            $this->audit->record($actor, 'tax_form.figures_listed', $actor);
            $filer = $this->filerDetails();
            return ['year' => $year, 'after' => $after?->value, 'items' => $items,
                'next_after' => $more ? end($students)['student_id'] : null,
                'filer_ready' => $filer !== null, 'current_year' => (int) $this->now()->format('Y')];
        });
    }

    /** One student's figures with every posting of the year behind them. */
    public function student(int $year, EntityId $student): array
    {
        $actor = $this->actor();
        $year = $this->year($year);
        return $this->transactions->run(function () use ($actor, $year, $student): array {
            $record = $this->figures->student($student) ?? throw new RecordNotFoundException();
            $this->notOwn($record, $actor);
            $result = $this->compute($year, [$record], true)[$student->value];
            $classifications = [];
            foreach ($result['lines'] as &$line) {
                if ($line['manual'] && !$line['reversal']) {
                    $key = $line['account_id'] . ':' . $line['operation_id'];
                    $classifications[$key] ??= $this->figures->classification(
                        new EntityId($line['account_id']),
                        new EntityId($line['operation_id']),
                    );
                    $line['classification_sequence'] = $classifications[$key]['sequence'];
                    $line['classified_qualified'] = $classifications[$key]['qualified'] === true;
                }
            }
            unset($line);
            unset($result['owner_user_id']);
            $this->audit->record($actor, 'tax_form.figures_viewed', $student);
            return ['year' => $year] + $result;
        });
    }

    /** A printable student copy: the filer's whole EIN, the student's TIN truncated to its last four digits. */
    public function copy(int $year, EntityId $student): array
    {
        $actor = $this->actor();
        $year = $this->year($year);
        return $this->transactions->run(function () use ($actor, $year, $student): array {
            $record = $this->figures->student($student) ?? throw new RecordNotFoundException();
            $this->notOwn($record, $actor);
            $filer = $this->filerDetails() ?? throw new ValidationException([['field' => 'filer',
                'message' => trans('Save the filer details before printing a student copy.')]]);
            $result = $this->compute($year, [$record], true)[$student->value];
            if ($result['status'] !== 'form') {
                throw new ValidationException([['field' => 'year', 'message' => trans(
                    'No 1098-T is needed for this student and year.'
                )]]);
            }
            $lastFour = $this->ssn->read(new EntityId($record['person_id']), $this->budget())->lastFour();
            $this->audit->record($actor, 'tax_form.copy_viewed', $student);
            return [
                'year' => $year, 'student_id' => $student->value,
                'filer' => ['name' => $this->institution->name() ?? ''] + $filer->stored()
                    + ['ein_formatted' => $filer->formattedEin()],
                'student' => ['name' => $result['name'], 'institutional_id' => $result['institutional_id'],
                    'tin_masked' => $lastFour === null ? null : '***-**-' . $lastFour,
                    'address' => $result['address']],
                'boxes' => array_intersect_key($result, array_flip(['box1_minor', 'box4_minor', 'box5_minor',
                    'box6_minor', 'box7', 'box8', 'box9'])),
            ];
        });
    }

    private function budget(): HistoryReadBudget
    {
        return new HistoryReadBudget(
            maximumEvents: PersonSsnReader::MAX_EVENTS,
            maximumBytes: 2097152,
            maximumMilliseconds: 5000,
        );
    }

    public const array EXPORT_COLUMNS = [
        'tax_year', 'filer_name', 'filer_ein', 'filer_address_line1', 'filer_address_line2', 'filer_city',
        'filer_region', 'filer_postal_code', 'filer_country', 'filer_phone', 'account_number', 'student_tin',
        'student_first_name', 'student_last_name', 'student_address', 'student_city', 'student_region',
        'student_postal_code', 'student_country', 'box1', 'box4', 'box5', 'box6', 'box7', 'box8', 'box9',
        'address_missing', 'tin_missing',
    ];

    /**
     * Every student-year that needs a form, for the institution's filer or tax vendor. The reason and the export
     * are recorded; the whole TIN leaves only in the returned rows.
     *
     * @return array{forms:int,rows:list<list<string>>}
     */
    public function export(int $year, #[\SensitiveParameter] string $reason): array
    {
        $actor = $this->actor([...self::READ, self::TIN]);
        $year = $this->year($year);
        $reason = $this->reason($reason);
        return $this->transactions->run(function () use ($actor, $year, $reason): array {
            $filer = $this->filerDetails() ?? throw new ValidationException([['field' => 'filer',
                'message' => trans('Save the filer details before exporting.')]]);
            $name = $this->institution->name() ?? throw new ValidationException([['field' => 'filer',
                'message' => trans('Set the institution name in Institution settings before exporting.')]]);
            $calculator = $this->calculator();
            $rows = [self::EXPORT_COLUMNS];
            $after = null;
            $seen = 0;
            do {
                $students = $this->figures->candidates(
                    $calculator->startOf($year),
                    $calculator->startOf($year + 1),
                    $after,
                    self::EXPORT_BATCH,
                );
                $seen += count($students);
                if ($seen > self::EXPORT_MAXIMUM) {
                    throw new \Domain\Shared\EventSourcing\HistoryReadLimitException();
                }
                $people = array_column($students, null, 'student_id');
                foreach ($this->compute($year, $students, true) as $id => $form) {
                    if ($form['status'] !== 'form') {
                        continue;
                    }
                    $tin = $this->ssn->read(new EntityId($people[$id]['person_id']), $this->budget())->number();
                    $address = $form['address'];
                    $rows[] = [
                        (string) $year, $name, $filer->ein, $filer->addressLine1, $filer->addressLine2,
                        $filer->city, $filer->region, $filer->postalCode, $filer->countryCode,
                        $filer->contactPhone, $form['institutional_id'], $tin ?? '', $form['given_name'],
                        $form['family_name'],
                        $address === null ? '' : trim(preg_replace('/\s*\R\s*/u', ', ', $address['lines']) ?? ''),
                        $address['city'] ?? '', $address['region'] ?? '', $address['postal_code'] ?? '',
                        $address['country_code'] ?? '', self::money($form['box1_minor']),
                        self::money($form['box4_minor']), self::money($form['box5_minor']),
                        self::money($form['box6_minor']), $form['box7'] ? 'X' : '', $form['box8'] ? 'X' : '',
                        $form['box9'] ? 'X' : '', $address === null ? 'yes' : 'no', $tin === null ? 'yes' : 'no',
                    ];
                }
                $after = $students === [] ? null : new EntityId(end($students)['student_id']);
            } while (count($students) === self::EXPORT_BATCH);
            $forms = count($rows) - 1;
            $this->figures->recordExport($year, $forms, $actor, $this->stamp(), $reason);
            $this->audit->record($actor, 'tax_form.export_downloaded', $actor);
            return ['forms' => $forms, 'rows' => $rows];
        });
    }

    public static function money(int $minor): string
    {
        return intdiv($minor, 100) . '.' . str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
    }

    public function filer(): array
    {
        $this->actor();
        $stored = $this->figures->filer();
        $details = TaxFilerDetails::fromStored($stored['data']);
        return ['version' => $stored['version'], 'updated_at' => $stored['updated_at'],
            'institution_name' => $this->institution->name(), 'details' => $details?->view()];
    }

    public function saveFiler(int $version, #[\SensitiveParameter] array $input): void
    {
        $actor = $this->actor();
        $this->transactions->run(function () use ($actor, $version, $input): void {
            $stored = $this->figures->filer();
            if ($stored['version'] !== $version) {
                throw new ConcurrentModificationException();
            }
            $details = TaxFilerDetails::fromInput($input, TaxFilerDetails::fromStored($stored['data']));
            if (!$this->figures->saveFiler($details->stored(), $version, $actor, $this->stamp())) {
                throw new ConcurrentModificationException();
            }
            $this->audit->record($actor, 'tax_form.filer_saved', $actor);
        });
    }

    /** Marks a manual charge as qualified tuition or a fee, or not; earlier decisions stay recorded. */
    public function classify(
        EntityId $account,
        EntityId $operation,
        int $sequence,
        bool $qualified,
        #[\SensitiveParameter] string $reason,
    ): void {
        $actor = $this->actor();
        $reason = $this->reason($reason);
        $this->transactions->run(function () use ($actor, $account, $operation, $sequence, $qualified, $reason): void {
            $posting = $this->figures->posting($account, $operation) ?? throw new RecordNotFoundException();
            if (
                $posting['type'] !== EntryType::Charge->value
                || $posting['charge_source'] !== ChargeSource::Manual->value
            ) {
                throw new ValidationException([['field' => 'operation_id', 'message' => trans(
                    'Only a manual charge can be marked as qualified tuition or a fee.'
                )]]);
            }
            $this->notOwn(
                $this->figures->student(new EntityId($posting['student_id'])) ?? throw new RecordNotFoundException(),
                $actor,
            );
            if (
                !$this->figures->classify($account, $operation, $sequence, $qualified, $actor, $this->stamp(), $reason)
            ) {
                throw new ConcurrentModificationException();
            }
            $this->audit->record($actor, 'tax_form.charge_classified', $operation);
        });
    }

    /** Records an IRS exception, or a half-time or graduate answer, for one student and year. */
    public function adjust(
        EntityId $student,
        int $year,
        int $sequence,
        ?string $exclusion,
        ?bool $halfTime,
        ?bool $graduate,
        #[\SensitiveParameter] string $reason,
    ): void {
        $actor = $this->actor();
        $year = $this->year($year);
        $reason = $this->reason($reason);
        if ($exclusion !== null && !in_array($exclusion, self::EXCLUSIONS, true)) {
            throw new ValidationException([['field' => 'exclusion', 'message' => trans('Choose an IRS exception.')]]);
        }
        $this->transactions->run(function () use (
            $actor,
            $student,
            $year,
            $sequence,
            $exclusion,
            $halfTime,
            $graduate,
            $reason,
        ): void {
            $this->notOwn($this->figures->student($student) ?? throw new RecordNotFoundException(), $actor);
            if (
                !$this->figures->adjust(
                    $student,
                    $year,
                    $sequence,
                    $exclusion,
                    $halfTime,
                    $graduate,
                    $actor,
                    $this->stamp(),
                    $reason,
                )
            ) {
                throw new ConcurrentModificationException();
            }
            $this->audit->record($actor, 'tax_form.adjusted', $student);
        });
    }
}
