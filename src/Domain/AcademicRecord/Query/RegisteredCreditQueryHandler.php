<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\RegisteredCreditService;

final readonly class RegisteredCreditQueryHandler implements QueryHandler
{
    public function __construct(private RegisteredCreditService $credits)
    {
    }

    /** @return array<string, mixed> */
    public function handle(RegisteredCreditQuery|Query $query): array
    {
        /** @var RegisteredCreditQuery $query */
        $m = $query;
        return $this->credits->view($m->student, $m->section, $m->enrollment);
    }
}
