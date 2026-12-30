<?php

declare(strict_types=1);

namespace Infrastructure\EventSourcing;

/** Groups recorded stream types into the student-workflow areas an incident owner recognizes. */
final class HistoryDomains
{
    /** Checked in order; the first matching fragment decides. */
    private const array AREAS = [
        'imports' => ['imported_', '_import'],
        'aid' => ['aid_', 'sap_', 'isir', 'attendance_budget', 'pell', 'federal_', 'cost_of_attendance'],
        'finance' => ['account', 'ledger', 'payment', 'payer', 'tuition', 'fee', 'processor', 'statement', 'refund',
            'settlement', 'opening', 'journal', 'invoice', 'receipt', 'tax_form'],
        'identity' => ['person', 'institutional_identity', 'directory_privacy', 'user', 'account_owner'],
        'admissions' => ['application', 'admission', 'applicant', 'matriculation', 'offer'],
        'registration' => ['registration', 'waitlist', 'enrollment_agreement', 'drop_policy', 'prerequisite',
            'graduate_', 'section_', 'term_', 'enrollment', 'census'],
        'academic_records' => ['credit', 'grade', 'transcript', 'course', 'mark', 'transfer', 'academic', 'ceu',
            'certification', 'curriculum', 'catalog'],
        'student_lifecycle' => ['student', 'pursuit', 'standing', 'advis', 'degree', 'program', 'leave', 'load',
            'graduation', 'restriction', 'hold', 'cohort'],
        'employment' => ['employment', 'timesheet', 'position'],
    ];

    public static function of(string $type): string
    {
        foreach (self::AREAS as $area => $fragments) {
            foreach ($fragments as $fragment) {
                if (str_contains($type, $fragment)) {
                    return $area;
                }
            }
        }
        return 'other';
    }
}
