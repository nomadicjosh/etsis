<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Person\Service\PhotoImportService;
use Domain\Student\Service\StudentDirectoryPrivacy;

final readonly class PhotoImportPrivacyQueryHandler implements QueryHandler
{
    public function __construct(
        private StudentDirectoryPrivacy $privacy,
        private PhotoImportService $imports,
    ) {
    }

    public function handle(PhotoImportPrivacyQuery|Query $query): array
    {
        /** @var PhotoImportPrivacyQuery $query */
        return $this->privacy->photoImport($query->person, $this->imports);
    }
}
