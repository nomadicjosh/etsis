<?php

declare(strict_types=1);

namespace Domain\Import\ValueObject;

use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/**
 * One reviewed past course grade (kind "course") or transfer credit (kind "transfer") row. The student is named by
 * the source's own student ID from an earlier student import of the same source, or by institutional ID.
 */
final readonly class CourseHistoryImportRow
{
    public const array FIELDS = [
        'course' => [
            'required' => ['external_id', 'term_code', 'course_code', 'credits', 'grade'],
            'optional' => ['student_source_id', 'institutional_id', 'program_code', 'credits_earned', 'section_code'],
        ],
        'transfer' => [
            'required' => ['external_id', 'term_code', 'course_code', 'credits', 'grade', 'institution_name',
                'external_course_code'],
            'optional' => ['student_source_id', 'institutional_id', 'program_code', 'institution_code',
                'external_course_title', 'recorded_grade', 'completed_on'],
        ],
    ];

    public string $externalId;
    public ?string $studentSourceId;
    public ?string $institutionalId;
    public ?string $programCode;
    public string $termCode;
    public string $courseCode;
    public int $creditsMilli;
    public ?int $earnedMilli;
    public string $grade;
    public ?string $sectionCode;
    public ?string $institutionName;
    public ?string $institutionCode;
    public ?string $externalCourseCode;
    public ?string $externalCourseTitle;
    public ?string $recordedGrade;
    public ?string $completedOn;

    /** @param array<string,string> $v */
    private function __construct(public int $row, public string $kind, #[\SensitiveParameter] array $v)
    {
        if ($row < 2 || $row > 5001) {
            throw new InvalidArgumentException(trans('Use at most 5,000 rows per import.'));
        }
        $this->externalId = trim($v['external_id'] ?? '');
        if (
            $this->externalId === '' || mb_strlen($this->externalId) > 80 ||
            SpreadsheetText::isFormula($this->externalId) || preg_match('/[\x00-\x1F\x7F]/u', $this->externalId) === 1
        ) {
            throw new InvalidArgumentException(trans('Each row needs a printable source ID up to 80 characters.'));
        }
        $this->studentSourceId = self::optional($v['student_source_id'] ?? '', 80);
        $this->institutionalId = self::optional($v['institutional_id'] ?? '', 40);
        if (($this->studentSourceId === null) === ($this->institutionalId === null)) {
            throw new InvalidArgumentException(trans(
                'Name the student by the source\'s student ID or by institutional ID, not both.',
            ));
        }
        $program = strtoupper(trim($v['program_code'] ?? ''));
        if ($program !== '' && preg_match('/^[A-Z0-9._-]{1,80}$/D', $program) !== 1) {
            throw new InvalidArgumentException(trans('Use a program code of letters, numbers, dots or hyphens.'));
        }
        $this->programCode = $program === '' ? null : $program;
        $this->termCode = strtoupper(trim($v['term_code'] ?? ''));
        if (preg_match('/^[A-Z0-9\/._-]{1,22}$/D', $this->termCode) !== 1) {
            throw new InvalidArgumentException(trans('Use a term code of up to 22 letters, numbers or / . _ -.'));
        }
        $this->courseCode = strtoupper(trim($v['course_code'] ?? ''));
        if (preg_match('/^[A-Z0-9 ._-]{1,96}$/D', $this->courseCode) !== 1) {
            throw new InvalidArgumentException(
                trans('Use a course code of letters, numbers, spaces, dots or hyphens.'),
            );
        }
        $this->creditsMilli = self::credits($v['credits'] ?? '') ??
        throw new InvalidArgumentException(trans('Use credits from 0 to 999.999.'));
        $this->earnedMilli = self::credits($v['credits_earned'] ?? '');
        $this->grade = strtoupper(trim($v['grade'] ?? ''));
        if (preg_match('/^[A-Z0-9+.-]{1,12}$/D', $this->grade) !== 1) {
            throw new InvalidArgumentException(trans('Use a grade code of up to 12 letters, numbers or + . -.'));
        }
        $this->sectionCode = self::optional($v['section_code'] ?? '', 40);
        $transfer = $kind === 'transfer';
        $this->institutionName = self::optional($v['institution_name'] ?? '', 191);
        $this->externalCourseCode = self::optional($v['external_course_code'] ?? '', 96);
        if ($transfer && ($this->institutionName === null || $this->externalCourseCode === null)) {
            throw new InvalidArgumentException(trans('Each transfer row needs the sending institution and course.'));
        }
        if ($transfer && $this->creditsMilli < 1) {
            throw new InvalidArgumentException(trans('Transfer credit needs more than zero credits.'));
        }
        $code = strtoupper(trim($v['institution_code'] ?? ''));
        if ($code !== '' && preg_match('/^[A-Z0-9._-]{1,96}$/D', $code) !== 1) {
            throw new InvalidArgumentException(trans('Use an institution code of letters, numbers, dots or hyphens.'));
        }
        $this->institutionCode = $code === '' ? null : $code;
        $this->externalCourseTitle = self::optional($v['external_course_title'] ?? '', 191);
        $this->recordedGrade = self::optional($v['recorded_grade'] ?? '', 40);
        $completed = trim($v['completed_on'] ?? '');
        if ($completed !== '') {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $completed);
            if ($date === false || $date->format('Y-m-d') !== $completed) {
                throw new InvalidArgumentException(trans('Use a completion date as YYYY-MM-DD.'));
            }
        }
        $this->completedOn = $completed === '' ? null : $completed;
    }

    /** Older exports write 3,5 or 3.50; both mean three and a half credits. */
    private static function credits(string $value): ?int
    {
        $value = str_replace(',', '.', trim($value));
        if ($value === '') {
            return null;
        }
        if (preg_match('/^(\d{1,3})(?:\.(\d{1,3}))?$/D', $value, $m) !== 1) {
            throw new InvalidArgumentException(trans('Use credits from 0 to 999.999.'));
        }
        return (int) $m[1] * 1000 + (int) str_pad($m[2] ?? '0', 3, '0');
    }

    private static function optional(#[\SensitiveParameter] string $value, int $max): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (
            mb_strlen($value) > $max || !mb_check_encoding($value, 'UTF-8') ||
            preg_match('/[\x00-\x1F\x7F]/u', $value)
        ) {
            throw new InvalidArgumentException(trans('Use printable text within the column limits.'));
        }
        SpreadsheetText::refuseFormula($value);
        return $value;
    }

    /** @return array<string,int|string|null> */
    public function values(): array
    {
        return [
            'row' => $this->row,
            'external_id' => $this->externalId,
            'student_source_id' => $this->studentSourceId,
            'institutional_id' => $this->institutionalId,
            'program_code' => $this->programCode,
            'term_code' => $this->termCode,
            'course_code' => $this->courseCode,
            'credits_milli' => $this->creditsMilli,
            'earned_milli' => $this->earnedMilli,
            'grade' => $this->grade,
            'section_code' => $this->sectionCode,
            'institution_name' => $this->institutionName,
            'institution_code' => $this->institutionCode,
            'external_course_code' => $this->externalCourseCode,
            'external_course_title' => $this->externalCourseTitle,
            'recorded_grade' => $this->recordedGrade,
            'completed_on' => $this->completedOn,
        ];
    }

    /** @param array<string,mixed> $row */
    public static function from(string $kind, #[\SensitiveParameter] array $row): self
    {
        if (!isset(self::FIELDS[$kind]) || !is_int($row['row'] ?? null)) {
            throw new InvalidArgumentException(trans('Review the import again.'));
        }
        $values = [];
        foreach ([...self::FIELDS[$kind]['required'], ...self::FIELDS[$kind]['optional']] as $field) {
            $values[$field] = is_string($row[$field] ?? null) ? $row[$field] : '';
        }
        return new self($row['row'], $kind, $values);
    }
}
