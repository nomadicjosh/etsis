<?php

declare(strict_types=1);

namespace Domain\Import\ValueObject;

use Domain\Import\ImportedStudentRecord;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/** One reviewed student row: source identity, the person, and the imported program, start term and status. */
final readonly class StudentImportRow
{
    public const array REQUIRED = [
        'external_id', 'given_name', 'family_name', 'email', 'program_code', 'start_term_code',
    ];
    public const array OPTIONAL = ['institutional_id', 'status', 'end_term_code'];
    /** eduTrac program status letters, as exported from its student program table. */
    private const array LEGACY = ['a' => 'active', 'i' => 'inactive', 'w' => 'withdrawn', 'g' => 'graduated'];

    public string $externalId;
    public string $givenName;
    public string $familyName;
    public string $email;
    public ?string $institutionalId;
    public string $programCode;
    public string $startTermCode;
    public string $status;
    public ?string $endTermCode;

    public function __construct(
        public int $row,
        string $externalId,
        #[\SensitiveParameter] string $givenName,
        #[\SensitiveParameter] string $familyName,
        #[\SensitiveParameter] string $email,
        string $programCode,
        string $startTermCode,
        string $status = '',
        string $endTermCode = '',
        #[\SensitiveParameter] string $institutionalId = '',
    ) {
        if ($row < 2 || $row > 5001) {
            throw new InvalidArgumentException(trans('Use at most 5,000 students per import.'));
        }
        $this->externalId = trim($externalId);
        if (
            $this->externalId === '' || mb_strlen($this->externalId) > 80 ||
            SpreadsheetText::isFormula($this->externalId) ||
            preg_match('/[\x00-\x1F\x7F]/u', $this->externalId) === 1
        ) {
            throw new InvalidArgumentException(trans('Each student needs a printable source ID up to 80 characters.'));
        }
        $this->givenName = trim($givenName);
        $this->familyName = trim($familyName);
        foreach ([$this->givenName, $this->familyName] as $name) {
            self::text($name, 191, trans('Use printable given and family names up to 191 characters.'));
        }
        $this->email = strtolower(trim($email));
        if (strlen($this->email) > 191 || filter_var($this->email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException(trans('A valid email address is required for each student.'));
        }
        $this->programCode = strtoupper(trim($programCode));
        if (preg_match('/^[A-Z0-9._-]{1,80}$/D', $this->programCode) !== 1) {
            throw new InvalidArgumentException(trans('Use a program code of letters, numbers, dots or hyphens.'));
        }
        $this->startTermCode = strtoupper(trim($startTermCode));
        if (preg_match('/^[A-Z0-9\/._-]{1,22}$/D', $this->startTermCode) !== 1) {
            throw new InvalidArgumentException(trans('Use a start term code of up to 22 letters, numbers or / . _ -.'));
        }
        $end = strtoupper(trim($endTermCode));
        if ($end !== '' && preg_match('/^[A-Z0-9\/._-]{1,22}$/D', $end) !== 1) {
            throw new InvalidArgumentException(trans('Use an end term code of up to 22 letters, numbers or / . _ -.'));
        }
        $this->endTermCode = $end === '' ? null : $end;
        $value = strtolower(trim($status));
        $value = self::LEGACY[$value] ?? ($value === '' ? 'active' : $value);
        if (!in_array($value, ImportedStudentRecord::STATUSES, true)) {
            throw new InvalidArgumentException(trans('Use a status of active, inactive, withdrawn or graduated.'));
        }
        $this->status = $value;
        if ($this->status === 'active' && $this->endTermCode !== null) {
            throw new InvalidArgumentException(trans('An active student cannot have an end term.'));
        }
        $assigned = trim($institutionalId);
        if ($assigned !== '') {
            self::text($assigned, 40, trans('Use a printable institutional ID up to 40 characters.'));
        }
        $this->institutionalId = $assigned === '' ? null : $assigned;
    }

    private static function text(#[\SensitiveParameter] string $value, int $max, string $message): void
    {
        if (
            $value === '' || mb_strlen($value) > $max || !mb_check_encoding($value, 'UTF-8') ||
            preg_match('/[\x00-\x1F\x7F]/u', $value) === 1
        ) {
            throw new InvalidArgumentException($message);
        }
        SpreadsheetText::refuseFormula($value);
    }

    /** @return array<string,int|string|null> */
    public function values(): array
    {
        return [
            'row' => $this->row,
            'external_id' => $this->externalId,
            'given_name' => $this->givenName,
            'family_name' => $this->familyName,
            'email' => $this->email,
            'institutional_id' => $this->institutionalId,
            'program_code' => $this->programCode,
            'start_term_code' => $this->startTermCode,
            'status' => $this->status,
            'end_term_code' => $this->endTermCode,
        ];
    }

    /** @param array<string,mixed> $row */
    public static function from(#[\SensitiveParameter] array $row): self
    {
        $text = static fn(string $field): string => is_string($row[$field] ?? null) ? $row[$field] : '';
        if (!is_int($row['row'] ?? null)) {
            throw new InvalidArgumentException(trans('Review the student import again.'));
        }
        return new self(
            $row['row'],
            $text('external_id'),
            $text('given_name'),
            $text('family_name'),
            $text('email'),
            $text('program_code'),
            $text('start_term_code'),
            $text('status'),
            $text('end_term_code'),
            $text('institutional_id'),
        );
    }
}
