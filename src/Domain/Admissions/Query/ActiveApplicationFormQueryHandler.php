<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\ApplicationFormService;

final readonly class ActiveApplicationFormQueryHandler implements QueryHandler
{
    public function __construct(private ApplicationFormService $forms)
    {
    }

    public function handle(ActiveApplicationFormQuery|Query $query): array
    {
        /** @var ActiveApplicationFormQuery $query */
        return ApplicationFormQueryHandler::view($this->forms->active($query->program));
    }
}
