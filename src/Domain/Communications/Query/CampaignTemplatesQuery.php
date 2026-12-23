<?php

declare(strict_types=1);

namespace Domain\Communications\Query;

use Codefy\QueryBus\Query;
use Domain\Communications\Enum\TemplateLibraryScope;
use Domain\Shared\ValueObject\EntityId;

/** A page of the message template library. */
final readonly class CampaignTemplatesQuery implements Query
{
    public function __construct(
        public TemplateLibraryScope $scope,
        public ?EntityId $after = null,
    ) {
    }
}
