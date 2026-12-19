<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Admissions\Service\ApplicationRevisionService;

final readonly class ApplicationAnswerReceiptQueryHandler implements QueryHandler
{
    public function __construct(private ApplicationRevisionService $revisions)
    {
    }

    public function handle(ApplicationAnswerReceiptQuery|Query $query): ?array
    {
        /** @var ApplicationAnswerReceiptQuery $query */
        return $this->revisions->findReceipt($query->application, $query->reference, $query->mine);
    }
}
