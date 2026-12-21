<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\ValueObject;

/** Which reviewed academic date decision a confirmation records. */
enum AcademicDateDecisionScope: string
{
    case Chronology = 'chronology';
    case Details = 'details';
    case Completion = 'completion';
    case Period = 'period';
}
