<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\ApplicationFormService;

final readonly class ApplicationFormLevelsQueryHandler implements QueryHandler
{
    public function __construct(private ApplicationFormService $forms)
    {
    }

    public function handle(ApplicationFormLevelsQuery|Query $query): array
    {
        /** @var ApplicationFormLevelsQuery $query */
        return $this->forms->levels();
    }
}
