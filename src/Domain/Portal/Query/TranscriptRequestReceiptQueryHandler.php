<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\CampusService;

final readonly class TranscriptRequestReceiptQueryHandler implements QueryHandler
{
    public function __construct(
        private CampusService $campus,
    ) {
    }

    public function handle(TranscriptRequestReceiptQuery|Query $query): ?array
    {
        /** @var TranscriptRequestReceiptQuery $query */
        return $this->campus->transcriptReceipt($query->request, $query->student, $query->delivery, $query->recipient);
    }
}
