<?php

declare(strict_types=1);

namespace Domain\Reporting\Exception;

enum ReportProjectionIssue: string
{
    case Graduation = 'graduation';
    case AcademicDates = 'academic_dates';
    case Curriculum = 'curriculum';
    case AdvisingFollowUp = 'advising_follow_up';
}
