<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\RegisteredCreditService;

final readonly class RegisteredCreditHistoryQueryHandler implements QueryHandler
{
    public function __construct(private RegisteredCreditService $credits)
    {
    }

    /** @return array<string, mixed> */
    public function handle(RegisteredCreditHistoryQuery|Query $query): array
    {
        /** @var RegisteredCreditHistoryQuery $query */
        $m = $query;
        return $this->credits->history($m->student, $m->section, $m->enrollment, $m->cursor);
    }
}
