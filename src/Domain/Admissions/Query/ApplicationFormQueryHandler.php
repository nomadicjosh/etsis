<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\ApplicationForm;
use Domain\Admissions\Service\ApplicationFormService;

final readonly class ApplicationFormQueryHandler implements QueryHandler
{
    public function __construct(private ApplicationFormService $forms)
    {
    }

    public function handle(ApplicationFormQuery|Query $query): array
    {
        /** @var ApplicationFormQuery $query */
        return self::view($this->forms->get($query->form));
    }

    /** @return array<string, mixed> */
    public static function view(ApplicationForm $form): array
    {
        return ['id' => $form->id->value, 'program_id' => $form->programId?->value,
            'academic_level_id' => $form->academicLevelId?->value, 'name' => $form->name,
            'fields' => $form->fields, 'layout' => $form->layout,
            'status' => $form->status, 'version' => $form->version];
    }
}
