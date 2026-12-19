<?php

declare(strict_types=1);

namespace Domain\Rules\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Rules\Service\RuleService;

final readonly class RuleSetQueryHandler implements QueryHandler
{
    public function __construct(
        private RuleService $rules,
    ) {
    }

    public function handle(RuleSetQuery|Query $query): array
    {
        /** @var RuleSetQuery $query */
        return $this->rules->get($query->id);
    }
}
