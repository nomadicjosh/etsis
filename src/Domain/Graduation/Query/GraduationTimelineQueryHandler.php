<?php

declare(strict_types=1);

namespace Domain\Graduation\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Graduation\Service\GraduationService;

/** The service authorizes the read and records nothing beyond its audit. */
final readonly class GraduationTimelineQueryHandler implements QueryHandler
{
    public function __construct(private GraduationService $graduation)
    {
    }

    public function handle(GraduationTimelineQuery|Query $query): array
    {
        /** @var GraduationTimelineQuery $query */
        return $this->graduation->timeline($query->student, $query->pursuit, $query->channel, $query->cursor);
    }
}
