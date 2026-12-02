<?php

declare(strict_types=1);

namespace Infrastructure\Aid\Cod;

use DOMElement;
use Domain\Aid\ValueObject\PellCorrectedValueRules;
use Domain\Aid\ValueObject\PellDisbursementReportRules;
use InvalidArgumentException;

/** Full-response body tags are submitted values; only ResponseErrorValue supplies an actual correction. */
final class CodPellCorrectedValues
{
    private const array TAGS = ['DisbursementAmount' => 'amount_minor', 'DisbursementDate' => 'disbursed_on',
        'DisbursementReleaseIndicator' => 'actual', 'DisbursementSequenceNumber' => 'sequence',
        'PaymentPeriodStartDate' => 'period_starts_on', 'PaymentPeriodEndDate' => 'period_ends_on',
        'EnrollmentSchoolCode' => 'enrollment_school_code', 'EnrollmentStatus' => 'enrollment_status',
        'EnrollmentIntensity' => 'enrollment_intensity', 'ProgramCIPCode' => 'program.cip_code',
        'ProgramCIPCodeYear' => 'program.cip_year', 'ProgramCredentialLevel' => 'program.credential',
        'SpecialPrograms' => 'program.special', 'PublishedPgmLengthYears' => 'program.length_years',
        'PublishedPgmLengthMonths' => 'program.length_months', 'PublishedPgmLengthWeeks' => 'program.length_weeks',
        'WeeksProgramsAcademicYear' => 'program.academic_weeks'];
    private const string XSI = 'http://www.w3.org/2001/XMLSchema-instance';

    public function read(
        #[\SensitiveParameter] ?DOMElement $submitted,
        #[\SensitiveParameter] DOMElement $returned,
        ?string $processOn
    ): ?array {
        $response = self::one($returned, 'Response');
        $code = self::text($response, 'ResponseCode');
        if (!in_array($code, ['A', 'C'], true)) {
            return null;
        }
        $base = self::fields($submitted ?? $returned);
        $echo = $submitted === null ? [] : self::fields($returned);
        $conflicts = [];
        foreach ($echo as $field => $value) {
            if (!array_key_exists($field, $base) || $base[$field] !== $value) {
                $conflicts[] = $field;
            }
        }
        if (count(self::all($returned, 'CIP')) > 1) {
            $conflicts[] = 'program.cip_code';
        }
        $conflicts = array_values(array_unique($conflicts));
        sort($conflicts, SORT_STRING);
        if ($code === 'A' && $conflicts === []) {
            return null;
        }
        $status = $conflicts === [] ? 'complete' : 'contradictory';
        $edits = [];
        $seen = [];
        foreach ($code === 'C' ? self::all($response, 'EditProcessResult') : [] as $edit) {
            $field = self::TAGS[self::text($edit, 'ResponseErrorField') ?? ''] ?? null;
            $error = self::text($edit, 'ResponseErrorCode');
            $error = is_string($error) && preg_match('/^[0-9]{1,3}$/D', $error) === 1 ? $error : null;
            $element = self::one($edit, 'ResponseErrorValue');
            $state = $field === null || $error === null ? 'unsupported' : ($element === null ? 'unreported' :
                (in_array($element->getAttributeNS(self::XSI, 'nil'), ['true', '1'], true) ? 'nil' : 'value'));
            $value = null;
            if ($state === 'value') {
                try {
                    $value = self::normalize($field, $element->textContent);
                } catch (\Throwable) {
                    $state = 'invalid';
                }
            }
            // Neither unknown field names nor arbitrary upstream values cross this boundary.
            $edits[] = ['code' => $error, 'field' => $field,
                'state' => $state, 'value' => $value];
            if ($state === 'unsupported') {
                $status = $status === 'contradictory' ? $status : 'unsupported';
            } elseif ($state !== 'value') {
                $status = $status === 'complete' ? 'incomplete' : $status;
                $base[$field] = null;
            } else {
                if (array_key_exists($field, $seen) && $seen[$field] !== $value) {
                    $status = 'contradictory';
                }
                $seen[$field] = $value;
                $base[$field] = $value;
            }
        }
        $program = self::program($base);
        $values = ['number' => (int) $returned->getAttribute('Number'), 'sequence' => $base['sequence'] ?? null,
            'previous_sequence' => self::text($response, 'PreviousSequenceNumber') === null ? null
                : (int) self::text($response, 'PreviousSequenceNumber'),
            'amount_minor' => $base['amount_minor'] ?? null, 'disbursed_on' => $base['disbursed_on'] ?? null,
            'actual' => $base['actual'] ?? null, 'period_starts_on' => $base['period_starts_on'] ?? null,
            'period_ends_on' => $base['period_ends_on'] ?? null,
            'reporting' => ['enrollment_school_code' => $base['enrollment_school_code'] ?? null,
                'enrollment_status' => $base['enrollment_status'] ?? null,
                'enrollment_intensity' => $base['enrollment_intensity'] ?? null, 'program' => $program]];
        if (
            $status === 'complete' && ($edits === [] || $processOn === null || $program === null ||
            array_any(
                ['sequence', 'amount_minor', 'disbursed_on', 'actual', 'period_starts_on', 'period_ends_on'],
                static fn(string $key): bool => $values[$key] === null
            ) ||
            array_any(
                ['enrollment_school_code', 'enrollment_status', 'enrollment_intensity'],
                static fn(string $key): bool => $values['reporting'][$key] === null
            ))
        ) {
            $status = 'incomplete';
        }
        if (
            $values['period_starts_on'] !== null && $values['period_ends_on'] !== null &&
            $values['period_starts_on'] >= $values['period_ends_on']
        ) {
            $status = 'contradictory';
        }
        $result = ['status' => $status, 'process_on' => $processOn, 'values' => $values,
            'edits' => $edits, 'echo_conflicts' => $conflicts];
        PellCorrectedValueRules::descriptor($result);
        return $result;
    }

    private static function fields(#[\SensitiveParameter] DOMElement $element): array
    {
        $data = [];
        $cips = self::all($element, 'CIP');
        foreach (self::TAGS as $tag => $field) {
            $nodes = self::all($element, $tag);
            if (str_starts_with($field, 'program.') && $field !== 'program.cip_year') {
                foreach ($cips as $cip) {
                    $nodes = [...$nodes, ...self::all($cip, $tag)];
                }
            }
            foreach ($nodes as $node) {
                try {
                    $value = in_array($node->getAttributeNS(self::XSI, 'nil'), ['true', '1'], true) ? null
                    : self::normalize($field, $node->textContent);
                } catch (\Throwable) {
                    $value = null;
                }
                $data[$field] = array_key_exists($field, $data) && $data[$field] !== $value ? null : $value;
            }
        }
        return $data;
    }

    private static function normalize(string $field, #[\SensitiveParameter] string $value): mixed
    {
        if ($field === 'amount_minor') {
            if (preg_match('/^(0|[1-9][0-9]{0,8})(?:\.([0-9]{1,2}))?$/D', $value, $m) !== 1) {
                throw new InvalidArgumentException();
            }
            $value = (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0');
        } elseif (
            in_array($field, ['sequence', 'enrollment_intensity', 'program.cip_year', 'program.credential'], true)
        ) {
            if (preg_match('/^[0-9]{1,4}$/D', $value) !== 1) {
                throw new InvalidArgumentException();
            }
            $value = (int) $value;
        } elseif ($field === 'actual') {
            $value = match ($value) {
                'true', '1' => true, 'false', '0' => false,
                default => throw new InvalidArgumentException()
            };
        } elseif (str_starts_with($field, 'program.length_') || $field === 'program.academic_weeks') {
            if (preg_match('/^(0|[1-9][0-9]{0,2})(?:\.([0-9]{1,3}))?$/D', $value, $m) !== 1) {
                throw new InvalidArgumentException();
            }
            $value = $m[1] . '.' . str_pad($m[2] ?? '', 3, '0');
        }
        PellCorrectedValueRules::value($field, $value);
        return $value;
    }

    private static function program(#[\SensitiveParameter] array $data): ?array
    {
        $units = array_values(array_filter(['years', 'months', 'weeks'], static fn(string $unit): bool =>
            isset($data['program.length_' . $unit])));
        if (count($units) !== 1) {
            return null;
        }
        $program = ['cip_code' => $data['program.cip_code'] ?? null, 'cip_year' => $data['program.cip_year'] ?? null,
            'credential' => $data['program.credential'] ?? null, 'special' => $data['program.special'] ?? null,
            'length_unit' => $units[0], 'length' => $data['program.length_' . $units[0]],
            'academic_weeks' => $data['program.academic_weeks'] ?? null];
        try {
            PellDisbursementReportRules::program($program);
            return $program;
        } catch (\Throwable) {
            return null;
        }
    }

    private static function all(#[\SensitiveParameter] ?DOMElement $parent, string $name): array
    {
        $items = [];
        foreach ($parent?->childNodes ?? [] as $child) {
            if (
                $child instanceof DOMElement && $child->namespaceURI === $parent->namespaceURI &&
                $child->localName === $name
            ) {
                $items[] = $child;
            }
        }
        return $items;
    }

    private static function one(#[\SensitiveParameter] ?DOMElement $parent, string $name): ?DOMElement
    {
        return self::all($parent, $name)[0] ?? null;
    }

    private static function text(#[\SensitiveParameter] ?DOMElement $parent, string $name): ?string
    {
        return self::one($parent, $name)?->textContent;
    }
}
