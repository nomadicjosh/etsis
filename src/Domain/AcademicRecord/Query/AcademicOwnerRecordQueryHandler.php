<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\AcademicUpdatesService;

/** The service authorizes the owner and reads the credit's current, retained facts. */
final readonly class AcademicOwnerRecordQueryHandler implements QueryHandler
{
    public function __construct(private AcademicUpdatesService $updates)
    {
    }

    public function handle(AcademicOwnerRecordQuery|Query $query): array
    {
        /** @var AcademicOwnerRecordQuery $query */
        return $this->updates->ownerRecord($query->credit);
    }
}
