<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\RegisteredCreditService;

final readonly class RegisteredCreditReceiptQueryHandler implements QueryHandler
{
    public function __construct(private RegisteredCreditService $credits)
    {
    }

    /** @return array<string, mixed> */
    public function handle(RegisteredCreditReceiptQuery|Query $query): array
    {
        /** @var RegisteredCreditReceiptQuery $query */
        $m = $query;
        return $this->credits->receipt($m->student, $m->section, $m->enrollment, $m->operation);
    }
}
