<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Lms\Service\MoodleCategoryService;

final readonly class MoodleCategorySettingsQueryHandler implements QueryHandler
{
    public function __construct(
        private MoodleCategoryService $categories,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(MoodleCategorySettingsQuery|Query $query): array
    {
        /** @var MoodleCategorySettingsQuery $query */
        return $this->categories->settings();
    }
}
