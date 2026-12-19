<?php

declare(strict_types=1);

namespace Domain\Rules\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Rules\Service\RuleService;

final readonly class RuleSetPreviewQueryHandler implements QueryHandler
{
    public function __construct(
        private RuleService $rules,
    ) {
    }

    public function handle(RuleSetPreviewQuery|Query $query): array
    {
        /** @var RuleSetPreviewQuery $query */
        return $this->rules->preview($query->rules);
    }
}
