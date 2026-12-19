<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\AdmissionsService;

final readonly class AdmittedStudentQueryHandler implements QueryHandler
{
    public function __construct(private AdmissionsService $admissions)
    {
    }

    /** @return array<string,mixed> */
    public function handle(AdmittedStudentQuery|Query $query): array
    {
        /** @var AdmittedStudentQuery $query */
        $profile = $this->admissions->studentProfile($query->student);
        $student = $profile->student;
        return [
            "id" => $student->id->value,
            "person_id" => $student->personId->value,
            "institutional_id" => $profile->person->institutionalId->value,
            "program_id" => $student->programId->value,
            "entry_term_id" => $student->entryTermId->value,
            "active" => $student->active,
        ];
    }
}
